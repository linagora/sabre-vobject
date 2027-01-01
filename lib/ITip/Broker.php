<?php

namespace Sabre\VObject\ITip;

use Sabre\VObject\Component;
use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\Component\VEvent;
use Sabre\VObject\DateTimeParser;
use Sabre\VObject\InvalidDataException;
use Sabre\VObject\ParseException;
use Sabre\VObject\Property;
use Sabre\VObject\Reader;
use Sabre\VObject\Recur\EventIterator;
use Sabre\VObject\Recur\MaxInstancesExceededException;
use Sabre\VObject\Recur\NoInstancesException;
use Sabre\VObject\Settings;

/**
 * The ITip\Broker class is a utility class that helps with processing
 * so-called iTip messages.
 *
 * iTip is defined in rfc5546, stands for iCalendar Transport-Independent
 * Interoperability Protocol, and describes the underlying mechanism for
 * using iCalendar for scheduling, for example, through email (also known as
 * IMip) and CalDAV Scheduling.
 *
 * This class helps by:
 *
 * 1. Creating individual invites based on an iCalendar event for each
 *    attendee.
 * 2. Generating invite updates based on an iCalendar update. This may result
 *    in new invites, updates and cancellations for attendees, if that list
 *    changed.
 * 3. On the receiving end, it can create a local iCalendar event based on
 *    a received invite.
 * 4. It can also process an invite update on a local event, ensuring that any
 *    overridden properties from attendees are retained.
 * 5. It can create an accepted or declined iTip reply based on an invite.
 * 6. It can process a reply from an invite and update an events attendee
 *     status based on a reply.
 *
 * @copyright Copyright (C) fruux GmbH (https://fruux.com/)
 * @author Evert Pot (http://evertpot.com/)
 * @license http://sabre.io/license/ Modified BSD License
 */
class Broker
{
    /**
     * How far in the future, in seconds, a DTSTAMP may be: the clock of the
     * sender may be ahead.
     */
    private const DTSTAMP_MARGIN = 86400;

    /**
     * The parameter of an ATTENDEE of the organizer's copy telling the last
     * REPLY applied to it: its DTSTAMP, its SEQUENCE (empty without one) and
     * the instance it answers (a timestamp, or master), separated by slashes.
     * It is not sent to the attendees.
     */
    private const LAST_REPLY = 'X-LAST-REPLY';

    /**
     * This setting determines whether the rules for the SCHEDULE-AGENT
     * parameter should be followed.
     *
     * This is a parameter defined on ATTENDEE properties, introduced by RFC
     * 6638. This parameter allows a caldav client to tell the server 'Don't do
     * any scheduling operations'.
     *
     * If this setting is turned on, any attendees with SCHEDULE-AGENT set to
     * CLIENT will be ignored. This is the desired behavior for a CalDAV
     * server, but if you're writing an iTip application that doesn't deal with
     * CalDAV, you may want to ignore this parameter.
     */
    public bool $scheduleAgentServerRules = true;

    /**
     * Whether a REPLY from someone who is not an attendee of the event adds
     * them as an attendee (the "party crasher" of RFC 5546).
     *
     * Off by default: such a REPLY throws an ITipException and leaves the
     * stored object untouched. Otherwise anyone knowing the UID of an event
     * could add themselves to it, and receive its later updates.
     */
    public bool $acceptPartyCrashers = false;

    /**
     * The broker will try during 'parseEvent' figure out whether the change
     * was significant.
     *
     * It uses a few different ways to do this. One of these ways is seeing if
     * certain properties changed values. This list of specified here.
     *
     * This list is taken from:
     * * http://tools.ietf.org/html/rfc5546#section-2.1.4
     *
     * @var string[]
     */
    public array $significantChangeProperties = [
        'DTSTART',
        'DTEND',
        'DURATION',
        'DUE',
        'RRULE',
        'RDATE',
        'EXDATE',
        'STATUS',
    ];

    public array $changeProperties = [
        'LOCATION',
        'SUMMARY',
        'DESCRIPTION',
    ];

    /**
     * This method is used to process an incoming itip message.
     *
     * Examples:
     *
     * 1. A user is an attendee to an event. The organizer sends an updated
     * meeting using a new iTip message with METHOD:REQUEST. This function
     * will process the message and update the attendee's event accordingly.
     *
     * 2. The organizer cancelled the event using METHOD:CANCEL. We will update
     * the users event to state STATUS:CANCELLED.
     *
     * 3. An attendee sent a reply to an invite using METHOD:REPLY. We can
     * update the organizers event to update the ATTENDEE with its correct
     * PARTSTAT.
     *
     * The $existingObject is updated in-place. If there is no existing object
     * (because it's a new invite for example) a new object will be created.
     *
     * If an existing object does not exist, and the method was CANCEL or
     * REPLY, the message effectively gets ignored, and no 'existingObject'
     * will be created.
     *
     * The updated $existingObject is also returned from this function.
     *
     * If the iTip message was not supported, we will always return false.
     *
     * @return VCalendar|false|void|null
     *
     * @throws ITipException                 when the message is refused
     * @throws InvalidDataException
     * @throws MaxInstancesExceededException
     */
    public function processMessage(Message $itipMessage, ?VCalendar $existingObject = null)
    {
        // We only support events at the moment.
        if ('VEVENT' !== $itipMessage->component) {
            return false;
        }

        if (in_array($itipMessage->method, ['REQUEST', 'CANCEL'], true) && self::hasComponentNamedAsAProperty($itipMessage->message)) {
            // It would be stored in the copy of the recipient, where reading
            // that property fails. Only the answer of a REPLY is stored.
            throw new ITipException('The message has a component with the name of a property.');
        }

        switch ($itipMessage->method) {
            case 'REQUEST':
                return $this->processMessageRequest($itipMessage, $existingObject);

            case 'CANCEL':
                return $this->processMessageCancel($itipMessage, $existingObject);

            case 'REPLY':
                return $this->processMessageReply($itipMessage, $existingObject);

            default:
                // Unsupported iTip message
                return;
        }
    }

    /**
     * This function parses a VCALENDAR object and figure out if any messages
     * need to be sent.
     *
     * A VCALENDAR object will be created from the perspective of either an
     * attendee, or an organizer. You must pass a string identifying the
     * current user, so we can figure out who in the list of attendees or the
     * organizer we are sending this message on behalf of.
     *
     * It's possible to specify the current user as an array, in case the user
     * has more than one identifying href (such as multiple emails).
     *
     * It $oldCalendar is specified, it is assumed that the operation is
     * updating an existing event, which means that we need to look at the
     * differences between events, and potentially send old attendees
     * cancellations, and current attendees updates.
     *
     * If $calendar is null, but $oldCalendar is specified, we treat the
     * operation as if the user has deleted an event. If the user was an
     * organizer, this means that we need to send cancellation notices to
     * people. If the user was an attendee, we need to make sure that the
     * organizer gets the 'declined' message.
     *
     * @param VCalendar|string      $calendar
     * @param string|array          $userHref
     * @param VCalendar|string|null $oldCalendar
     *
     * @throws ITipException
     * @throws InvalidDataException
     * @throws ParseException
     * @throws SameOrganizerForAllComponentsException
     */
    public function parseEvent($calendar, $userHref, $oldCalendar = null): array
    {
        if ($oldCalendar) {
            if (is_string($oldCalendar)) {
                $oldCalendar = Reader::read($oldCalendar);
            }
            // Such a component may be stored: the event can still be changed
            // and deleted.
            $oldCalendar = self::withoutComponentsNamedAsProperties($oldCalendar);
            if (!self::events($oldCalendar)) {
                // We only support events at the moment
                return [];
            }

            $oldEventInfo = $this->parseEventInfo($oldCalendar);
        } else {
            $oldEventInfo = [
                'organizer' => null,
                'significantChangeHash' => '',
                'attendees' => [],
            ];
        }

        $userHref = (array) $userHref;

        if (!is_null($calendar)) {
            if (is_string($calendar)) {
                $calendar = Reader::read($calendar);
            }
            $calendar = self::withoutComponentsNamedAsProperties($calendar);
            if (!self::events($calendar)) {
                // We only support events at the moment
                return [];
            }
            $eventInfo = $this->parseEventInfo($calendar);
            if (!$eventInfo['attendees'] && !$oldEventInfo['attendees']) {
                // If there were no attendees on either side of the equation,
                // we don't need to do anything.
                return [];
            }
            if (!$eventInfo['organizer'] && !$oldEventInfo['organizer']) {
                // There was no organizer before or after the change.
                return [];
            }

            $baseCalendar = $calendar;

            // If the new object didn't have an organizer, the organizer
            // changed the object from a scheduling object to a non-scheduling
            // object. We just copy the info from the old object.
            if (!$eventInfo['organizer'] && $oldEventInfo['organizer']) {
                $eventInfo['organizer'] = $oldEventInfo['organizer'];
                $eventInfo['organizerName'] = $oldEventInfo['organizerName'];
            }
        } else {
            // The calendar object got deleted, we need to process this as a
            // cancellation / decline.
            if (!$oldCalendar) {
                // No old and no new calendar, there's nothing to do.
                return [];
            }

            $eventInfo = $oldEventInfo;

            // An attendee cannot send a scheduling reply without an organizer.
            if (!$eventInfo['organizer']) {
                return [];
            }

            if (in_array($eventInfo['organizer'], $userHref, true)) {
                // This is an organizer deleting the event.
                $eventInfo['attendees'] = [];
                // Increasing the sequence, but only if the organizer deleted
                // the event. It stays at PHP_INT_MAX: past it, PHP makes it a
                // float, which Message::$sequence refuses.
                if ($eventInfo['sequence'] < PHP_INT_MAX) {
                    ++$eventInfo['sequence'];
                }
            } else {
                // This is an attendee deleting the event.
                foreach ($eventInfo['attendees'] as $key => $attendee) {
                    if (in_array($attendee['href'], $userHref, true)) {
                        // Declining the instances the attendee has: there may
                        // be no master, or the attendee may not be on it.
                        foreach ($attendee['instances'] as $id => $instance) {
                            $eventInfo['attendees'][$key]['instances'][$id]['partstat'] = 'DECLINED';
                        }
                    }
                }
            }
            $baseCalendar = $oldCalendar;
        }

        // Check if the user is the organizer
        if (in_array($eventInfo['organizer'], $userHref, true)) {
            return $this->parseEventForOrganizer($baseCalendar, $eventInfo, $oldEventInfo);
        }

        // Check if the user is an attendee
        foreach ($eventInfo['attendees'] as $attendee) {
            if (in_array($attendee['href'], $userHref, true)) {
                // If this is a event update, we always generate a reply
                if ($oldCalendar) {
                    return $this->parseEventForAttendee($baseCalendar, $eventInfo, $oldEventInfo, $attendee['href']);
                }

                // If this is a new event, we only generate a reply if the participation status is set
                foreach ($attendee['instances'] as $instance) {
                    if (isset($instance['partstat']) && 'NEEDS-ACTION' !== $instance['partstat']) {
                        // Attendee has responded (ACCEPTED/DECLINED/TENTATIVE) - generate REPLY
                        return $this->parseEventForAttendee($baseCalendar, $eventInfo, $oldEventInfo, $attendee['href']);
                    }
                }

                // User is attendee but no response to process
                break;
            }
        }

        return [];
    }

    /**
     * Processes incoming REQUEST messages.
     *
     * This is message from an organizer, and is either a new event
     * invite, or an update to an existing one.
     *
     * @throws ITipException when an existing object is not organized by the sender,
     *                       or was updated by a later message
     */
    protected function processMessageRequest(Message $itipMessage, ?VCalendar $existingObject = null): ?VCalendar
    {
        if (!$existingObject) {
            // This is a new invite, and we're just going to copy over
            // all the components from the invite.
            self::assertOneOrganizer($itipMessage->message);
            $existingObject = new VCalendar();
            foreach ($itipMessage->message->getComponents() as $component) {
                $added = clone $component;
                self::normalizeDtStamp($added);
                $existingObject->add($added);
            }
        } else {
            $this->assertSenderOrganizesExistingObject($itipMessage, $existingObject);
            $this->assertNotOlderThanExistingObject($itipMessage, $existingObject);

            // We need to update an existing object with all the new information.
            // We start by removing all non-VEVENT components (VTIMEZONE, etc.)
            $removed = array_filter(
                $existingObject->getComponents(),
                static fn (Component $component) => 'VEVENT' !== $component->name
            );

            // Then we search for a master event in the iTip, if we find it we remove all VEVENT from the original
            // calendar object, as we will later add new components from the iTip
            foreach (self::events($itipMessage->message) as $vEvent) {
                if (!isset($vEvent->{'RECURRENCE-ID'})) {
                    // Not the properties named VEVENT.
                    $removed = [...$removed, ...self::events($existingObject)];

                    break;
                }
            }
            $existingObject->removeChildren($removed);

            try {
                $this->mergeRequestComponents($itipMessage->message, $existingObject);
            } catch (\Throwable $e) {
                // A message that is refused changes nothing.
                foreach ($removed as $component) {
                    $existingObject->add($component);
                }
                throw $e;
            }
        }

        return $existingObject;
    }

    /**
     * Adds the components of a REQUEST to the existing object, each exception
     * to a recurring event in place of the first one of the same date.
     *
     * The exceptions of the existing object are indexed by their date once,
     * in their order and only as far as the search goes: a date that is not
     * valid is an error when the search reaches it, not when an exception
     * before it is the one to replace. Nothing is added nor replaced then.
     *
     * @throws InvalidDataException
     */
    private function mergeRequestComponents(VCalendar $message, VCalendar $existingObject): void
    {
        // The stored events, then the ones added from the message, which a
        // later exception of the same date replaces too.
        $events = self::events($existingObject);
        $position = 0;
        /** @var array<int, \SplQueue<Component>> $exceptions the ones read so far, by timestamp */
        $exceptions = [];
        $exceptionCount = 0;
        $replaced = [];
        $allAdded = [];

        try {
            foreach ($message->getComponents() as $component) {
                if ('VEVENT' !== $component->name) {
                    $allAdded[] = $existingObject->add(clone $component);
                    continue;
                }
                if (isset($component->{'RECURRENCE-ID'})) {
                    // Without any exception to compare it with, the date of
                    // this one is not read.
                    $timestamp = $exceptionCount > 0 ? self::recurrenceId($component)->getTimestamp() : null;
                    while ((null === $timestamp || !isset($exceptions[$timestamp])) && isset($events[$position])) {
                        $vEvent = $events[$position++];
                        if (isset($vEvent->{'RECURRENCE-ID'})) {
                            $date = self::recurrenceId($vEvent)->getTimestamp();
                            $exceptions[$date] ??= new \SplQueue();
                            $exceptions[$date]->enqueue($vEvent);
                            ++$exceptionCount;
                            $timestamp ??= self::recurrenceId($component)->getTimestamp();
                        }
                    }
                    if (null !== $timestamp && isset($exceptions[$timestamp])) {
                        $replaced[] = $exceptions[$timestamp]->dequeue();
                        --$exceptionCount;
                        if ($exceptions[$timestamp]->isEmpty()) {
                            unset($exceptions[$timestamp]);
                        }
                    }
                }

                $added = clone $component;
                self::normalizeDtStamp($added);
                $existingObject->add($added);
                $allAdded[] = $added;
                $events[] = $added;
            }
        } catch (\Throwable $e) {
            $existingObject->removeChildren($allAdded);
            throw $e;
        }
        // All at once: each removal goes through the list of events.
        $existingObject->removeChildren($replaced);
    }

    /**
     * Processes incoming CANCEL messages.
     *
     * This is a message from an organizer, and means that either an
     * attendee got removed from an event, or an event got cancelled
     * altogether.
     *
     * @throws ITipException when the existing object is not organized by the sender,
     *                       or was updated by a later message
     */
    protected function processMessageCancel(Message $itipMessage, ?VCalendar $existingObject = null): ?VCalendar
    {
        if (!$existingObject) {
            // The event didn't exist in the first place, so we're just
            // ignoring this message.
        } else {
            $this->assertSenderOrganizesExistingObject($itipMessage, $existingObject);
            $this->assertNotOlderThanExistingObject($itipMessage, $existingObject);

            $receivedEvents = self::events($itipMessage->message);
            $sent = self::lastDtStamp($receivedEvents);
            // Read once: a CANCEL may be about many instances.
            $receivedSequences = self::sequencesByInstance($receivedEvents);
            $lastSequence = self::lastSequence($receivedEvents);
            $instancesToCancel = [];

            $cancelWholeEvent = false;

            // Finding all the instances that are cancelled.
            foreach ($receivedEvents as $vevent) {
                if (isset($vevent->{'RECURRENCE-ID'})) {
                    $recurdate = self::recurrenceId($vevent);
                    $recurIdTimestamp = $recurdate->getTimeStamp();

                    $instancesToCancel[$recurIdTimestamp] = $recurdate;
                } else {
                    // Master is present if it's a non recurring event or if the whole recurring event is cancelled
                    $cancelWholeEvent = true;
                }
            }

            $masterObject = null;
            foreach (self::events($existingObject) as $vevent) {
                if (!isset($vevent->{'RECURRENCE-ID'})) {
                    $masterObject = $vevent;
                }
            }

            // Changed once all the dates are read: a message that is refused
            // changes nothing.
            $cancelledEvents = [];
            $cancelledOverrides = [];
            foreach (self::events($existingObject) as $vevent) {
                $recurIdTimestamp = isset($vevent->{'RECURRENCE-ID'}) ? self::recurrenceId($vevent)->getTimeStamp() : 'master';

                // Without a master there is no EXDATE to record the
                // cancellation, and removing the override could leave the
                // calendar without any VEVENT: the override is marked
                // cancelled instead.
                if ($cancelWholeEvent || (!$masterObject && isset($instancesToCancel[$recurIdTimestamp]))) {
                    $cancelledEvents[] = $vevent;
                } elseif (isset($instancesToCancel[$recurIdTimestamp])) {
                    $cancelledOverrides[] = $vevent;
                }
            }
            foreach ($cancelledEvents as $vevent) {
                $vevent->STATUS = 'CANCELLED';
                self::recordCancel($vevent, $receivedSequences, $lastSequence, $sent);
            }

            // Without a master, the cancelled instances were marked above and
            // there is no EXDATE to update.
            if (!$cancelWholeEvent && $masterObject) {
                $exDates = [];
                // VALUE=TEXT or VALUE=PERIOD gives DTSTART another class.
                if (!$masterObject->DTSTART instanceof Property\ICalendar\DateTime) {
                    throw new InvalidDataException('The DTSTART of an event MUST be a DATE or DATE-TIME value.');
                }
                $masterTimeZone = $masterObject->DTSTART->getDateTime()->getTimeZone();

                // EXDATE is a repeatable property: all its lines are merged below.
                $exDateLists = [$exDates];
                foreach ($masterObject->select('EXDATE') as $exDateProperty) {
                    if (!$exDateProperty instanceof Property\ICalendar\DateTime) {
                        throw new InvalidDataException('An EXDATE MUST hold DATE or DATE-TIME values.');
                    }
                    $exDateLists[] = $exDateProperty->getDateTimes();
                }
                $exDates = array_merge(...$exDateLists);

                if ($exDates) {
                    // We only need to update the first timezone, because
                    // setDateTimes will match all other timezones to the
                    // first.

                    $exDates[0] = $exDates[0]->setTimeZone($masterTimeZone);

                    foreach ($exDates as $exDate) {
                        $exDateTimeStamp = $exDate->getTimeStamp();

                        if (isset($instancesToCancel[$exDateTimeStamp])) {
                            unset($instancesToCancel[$exDateTimeStamp]);
                        }
                    }
                }

                foreach ($instancesToCancel as $instance) {
                    $instance = $instance->setTimezone($masterTimeZone);
                    $exDates[] = $instance;
                }

                self::recordCancel($masterObject, $receivedSequences, $lastSequence, $sent);
                $masterObject->remove('EXDATE');

                $masterObject->add('EXDATE', array_values($exDates), $masterObject->DTSTART->hasTime() ? [] : ['VALUE' => 'DATE']);

                // If TZ has been translated to a standard TZ during conversion, we're putting back the original name
                if (isset($masterObject->EXDATE['TZID'])) {
                    $masterObject->EXDATE['TZID'] = $masterObject->DTSTART['TZID'];
                }
            }
            $existingObject->removeChildren($cancelledOverrides);
        }

        return $existingObject;
    }

    /**
     * Processes incoming REPLY messages.
     *
     * The message is a reply. This is for example an attendee telling
     * an organizer he accepted the invite, or declined it.
     *
     * @throws ITipException                 when the sender is not an ATTENDEE of the REPLY,
     *                                       when the sender is not an attendee and party crashers are refused,
     *                                       when the REPLY is about more than Settings::$maxRecurrences instances,
     *                                       or when it is older than what is stored
     * @throws InvalidDataException
     * @throws MaxInstancesExceededException
     */
    protected function processMessageReply(Message $itipMessage, ?VCalendar $existingObject = null): ?VCalendar
    {
        // A reply can only be processed based on an existing object.
        // If the object is not available, the reply is ignored.
        if (!$existingObject) {
            return null;
        }
        $instances = [];
        $requestStatus = '2.0';

        // Finding all the instances the attendee replied to.
        foreach (self::events($itipMessage->message) as $vevent) {
            // Use the Unix timestamp returned by getTimestamp as a unique identifier for the recurrence.
            // The Unix timestamp will be the same for an event, even if the reply from the attendee
            // used a different format/timezone to express the event date-time.
            $recurIdDateTime = self::recurrenceId($vevent);
            $recurIdTimestamp = $recurIdDateTime ? $recurIdDateTime->getTimestamp() : 'master';
            if (!$vevent->ATTENDEE) {
                // A reply without an attendee does not tell who replied.
                continue;
            }
            // Only the one who replies should be an ATTENDEE of a REPLY (RFC
            // 5546 section 3.2.3), but some list all those of the event: only
            // the answer of the sender counts.
            $attendee = null;
            foreach ($vevent->select('ATTENDEE') as $repliedAttendee) {
                if ($repliedAttendee instanceof Property && self::isSameAddress($repliedAttendee, $itipMessage->sender)) {
                    $attendee = $repliedAttendee;
                    break;
                }
            }
            if (!$attendee) {
                throw new ITipException('The sender of the REPLY is not one of its ATTENDEEs.');
            }
            // These values are copied into the stored object, which is not
            // validated again: a PARTSTAT must be a token, and a request
            // status must be a statcode (RFC 5545 section 3.8.8.3).
            $partstat = isset($attendee['PARTSTAT']) ? (string) $attendee['PARTSTAT']->getValue() : 'NEEDS-ACTION';
            if (!preg_match('/^[A-Za-z0-9-]+\z/', $partstat)) {
                continue;
            }
            $instances[$recurIdTimestamp] = [
                'partstat' => $partstat,
                'recurIdDateTime' => $recurIdDateTime,
                'sequence' => self::sequence($vevent) ?? $itipMessage->sequence,
            ];
            if ($status = $vevent->firstProperty('REQUEST-STATUS')) {
                [$statusCode] = explode(';', (string) $status->getValue());
                if (preg_match('/^[0-9]+(\.[0-9]+){1,2}\z/', $statusCode)) {
                    $requestStatus = $statusCode;
                }
            }
        }

        // An attendee replies to some instances, not to more than a series
        // may have: each one is looked up in the stored object.
        if (Settings::$maxRecurrences >= 0 && count($instances) > Settings::$maxRecurrences) {
            throw new ITipException('The REPLY is about more instances than the '.Settings::$maxRecurrences.' a series may have.');
        }

        if (!$this->acceptPartyCrashers) {
            $this->assertSenderAttendsRepliedInstances($itipMessage, $existingObject, array_keys($instances));
        }

        $sent = self::replyDate($itipMessage);
        $instances = self::withoutOlderReplies($instances, $sent, $itipMessage->sender, $existingObject);

        // Now we need to loop through the original organizer event, to find
        // all the instances where we have a reply for.
        $masterObject = null;
        foreach (self::events($existingObject) as $vevent) {
            // Use the Unix timestamp returned by getTimestamp as a unique identifier for the recurrence.
            $recurIdTimestamp = isset($vevent->{'RECURRENCE-ID'}) ? self::recurrenceId($vevent)->getTimestamp() : 'master';
            if ('master' === $recurIdTimestamp) {
                // The first master, the one the attendees of a REPLY are checked against.
                $masterObject ??= $vevent;
            }
            if (isset($instances[$recurIdTimestamp])) {
                $attendeeFound = false;
                if (isset($vevent->ATTENDEE)) {
                    foreach ($vevent->ATTENDEE as $attendee) {
                        if (self::isSameAddress($attendee, $itipMessage->sender)) {
                            $attendeeFound = true;
                            $attendee['PARTSTAT'] = $instances[$recurIdTimestamp]['partstat'];
                            $attendee['SCHEDULE-STATUS'] = $requestStatus;
                            // Un-setting the RSVP status, because we now know
                            // that the attendee already replied.
                            unset($attendee['RSVP']);
                            self::recordReply($attendee, $sent, $instances[$recurIdTimestamp]['sequence'], $recurIdTimestamp);
                            break;
                        }
                    }
                }
                if (!$attendeeFound && $this->acceptPartyCrashers) {
                    // Adding a new attendee. The iTip documentation calls this
                    // a party crasher.
                    $attendee = $vevent->add('ATTENDEE', $itipMessage->sender, [
                        'PARTSTAT' => $instances[$recurIdTimestamp]['partstat'],
                    ]);
                    if ($itipMessage->senderName) {
                        $attendee['CN'] = $itipMessage->senderName;
                    }
                    self::recordReply($attendee, $sent, $instances[$recurIdTimestamp]['sequence'], $recurIdTimestamp);
                }
                unset($instances[$recurIdTimestamp]);
            }
        }

        if (!$masterObject) {
            // No master object, we can't add new instances.
            return null;
        }
        // If we got replies to instances that did not exist in the
        // original list, it means that new exceptions must be created.
        $newObjects = $this->findReplyInstances($existingObject, $itipMessage->uid, $instances);
        foreach ($instances as $recurIdTimestamp => $instance) {
            if (!isset($newObjects[$recurIdTimestamp])) {
                // Invalid recurrence id. Skipping this object.
                continue;
            }
            $newObject = $newObjects[$recurIdTimestamp];

            unset(
                $newObject->RRULE,
                $newObject->EXDATE,
                $newObject->RDATE
            );
            // The attendees replied to the master, not to this instance.
            self::removeLastReplies($newObject);
            $attendeeFound = false;
            if (isset($newObject->ATTENDEE)) {
                foreach ($newObject->ATTENDEE as $attendee) {
                    if (self::isSameAddress($attendee, $itipMessage->sender)) {
                        $attendeeFound = true;
                        $attendee['PARTSTAT'] = $instance['partstat'];
                        self::recordReply($attendee, $sent, $instance['sequence'], $recurIdTimestamp);
                        break;
                    }
                }
            }
            if (!$attendeeFound) {
                if (!$this->acceptPartyCrashers) {
                    // Not an instance of the master the sender attends.
                    continue;
                }
                // Adding a new attendee
                $attendee = $newObject->add('ATTENDEE', $itipMessage->sender, [
                    'PARTSTAT' => $instance['partstat'],
                ]);
                if ($itipMessage->senderName) {
                    $attendee['CN'] = $itipMessage->senderName;
                }
                self::recordReply($attendee, $sent, $instance['sequence'], $recurIdTimestamp);
            }
            $existingObject->add($newObject);
        }

        return $existingObject;
    }

    /**
     * Finds, among the first 1000 instances of the series, the ones a REPLY
     * is about, keyed by their RECURRENCE-ID timestamp.
     *
     * The series is expanded once for all of them: expanding it again for
     * each one let a REPLY with many RECURRENCE-IDs that are not instances
     * cost 1000 instances each. The stored overrides were updated by the
     * caller already, so only the instances of the master are looked at.
     *
     * @param array<int|string, mixed> $instances the replied instances, keyed by RECURRENCE-ID timestamp
     *
     * @return array<int, VEvent>
     *
     * @throws InvalidDataException
     * @throws MaxInstancesExceededException
     */
    private function findReplyInstances(VCalendar $existingObject, ?string $uid, array $instances): array
    {
        $wanted = array_filter(array_keys($instances), is_int(...));
        if (!$wanted) {
            return [];
        }
        // Each instance is a copy of the master, most of them only to read its
        // RECURRENCE-ID: they share the children of one copy of the master.
        $events = [];
        $master = null;
        foreach (null === $uid || '' === $uid ? [] : $existingObject->getByUID($uid) as $event) {
            if (!$event instanceof VEvent) {
                continue;
            }
            if (!isset($event->{'RECURRENCE-ID'})) {
                if ($master) {
                    // The iterator would take the last master: the REPLY was
                    // checked against the first one.
                    continue;
                }
                $event = clone $event;
                $master = $event;
            }
            $events[] = $event;
        }
        try {
            $recurrenceIterator = new EventIterator([] !== $events ? $events : $existingObject, $uid);
        } catch (NoInstancesException) {
            // The series has no instance the reply could be about.
            return [];
        }
        $master?->shareChildren();

        // The RECURRENCE-ID of an instance is its start, written as the
        // master writes its DTSTART: a floating time is read back in the
        // default time zone, so it can be a day away from the instance.
        $last = max($wanted) + 2 * 86400;
        $found = [];
        for ($iterations = 1000; $recurrenceIterator->valid() && $iterations > 0; --$iterations) {
            if (null === $recurrenceIterator->getCurrentOverride()) {
                if ($recurrenceIterator->getDtStart()->getTimestamp() > $last) {
                    break;
                }
                $newObject = $recurrenceIterator->getEventObject();
                // Compare the Unix timestamps: a matching recurrence may
                // have been expressed in a different format or time zone.
                $timestamp = $newObject->{'RECURRENCE-ID'}->getDateTime()->getTimestamp();
                if (isset($instances[$timestamp]) && !isset($found[$timestamp])) {
                    $found[$timestamp] = $newObject;
                    if (count($found) === count($wanted)) {
                        break;
                    }
                }
            }
            $recurrenceIterator->next();
        }

        return $found;
    }

    /**
     * This method is used in cases where an event got updated, and we
     * potentially need to send emails to attendees to let them know of updates
     * in the events.
     *
     * We will detect which attendees got added, which got removed and create
     * specific messages for these situations.
     */
    protected function parseEventForOrganizer(VCalendar $calendar, array $eventInfo, array $oldEventInfo): array
    {
        // Merging attendee lists.
        $attendees = [];
        foreach ($oldEventInfo['attendees'] as $attendee) {
            $attendees[$attendee['href']] = [
                'href' => $attendee['href'],
                'oldInstances' => $attendee['instances'],
                'newInstances' => [],
                'name' => $attendee['name'],
                'forceSend' => null,
            ];
        }
        foreach ($eventInfo['attendees'] as $attendee) {
            if (isset($attendees[$attendee['href']])) {
                $attendees[$attendee['href']]['name'] = $attendee['name'];
                $attendees[$attendee['href']]['newInstances'] = $attendee['instances'];
                $attendees[$attendee['href']]['forceSend'] = $attendee['forceSend'];
            } else {
                $attendees[$attendee['href']] = [
                    'href' => $attendee['href'],
                    'oldInstances' => [],
                    'newInstances' => $attendee['instances'],
                    'name' => $attendee['name'],
                    'forceSend' => $attendee['forceSend'],
                ];
            }
        }

        $messages = [];
        $firstEvent = null;
        $timezones = null;
        // What the events of the messages are copied from, by instance, and
        // for the master by the instances it excludes too: these events are
        // the same for every attendee, but for their alarm and DTSTAMP. Not
        // worth it for an organizer and an attendee.
        $sharesEvents = count($attendees) > 2;
        $eventSources = [];
        $masterSources = [];
        foreach ($attendees as $attendee) {
            // An organizer can also be an attendee. We should not generate any
            // messages for those.
            if ($attendee['href'] === $eventInfo['organizer']) {
                continue;
            }

            $message = new Message();
            $message->uid = $eventInfo['uid'];
            $message->component = 'VEVENT';
            $message->sequence = $eventInfo['sequence'];
            $message->sender = $eventInfo['organizer'];
            $message->senderName = $eventInfo['organizerName'];
            $message->recipient = $attendee['href'];
            $message->recipientName = $attendee['name'];

            // Creating the new iCalendar body.
            $icalMsg = new VCalendar();

            $timezones ??= self::timezoneSources($calendar);
            foreach ($timezones as $timezone) {
                $icalMsg->add(clone $timezone);
            }

            if (!$attendee['newInstances'] || 'CANCELLED' === $eventInfo['status']) {
                // If there are no instances the attendee is a part of, it means
                // the attendee was removed and we need to send them a CANCEL message.
                // Also If the meeting STATUS property was changed to CANCELLED
                // we need to send the attendee a CANCEL message.
                $message->method = 'CANCEL';

                // The attendee has the stored copy: a CANCEL older than it
                // could be discarded (RFC 5546 section 2.1.4), even when the
                // update lowered SEQUENCE.
                if (isset($oldEventInfo['sequence']) && (int) $oldEventInfo['sequence'] > (int) $message->sequence) {
                    $message->sequence = (int) $oldEventInfo['sequence'];
                }

                $icalMsg->METHOD = $message->method;

                $firstEvent ??= self::events($calendar)[0];
                /** @var VEvent $event */
                $event = $icalMsg->add('VEVENT', [
                    'UID' => $message->uid,
                    // An event without SEQUENCE has the default sequence 0.
                    'SEQUENCE' => $message->sequence ?? 0,
                    'DTSTAMP' => gmdate('Ymd\\THis\\Z'),
                ]);
                if (isset($firstEvent->SUMMARY)) {
                    $event->add('SUMMARY', $firstEvent->SUMMARY->getValue());
                }
                $event->add(clone $firstEvent->DTSTART);
                if (isset($firstEvent->DTEND)) {
                    $event->add(clone $firstEvent->DTEND);
                } elseif (isset($firstEvent->DURATION)) {
                    $event->add(clone $firstEvent->DURATION);
                }
                $org = $event->add('ORGANIZER', $eventInfo['organizer']);
                if ($eventInfo['organizerName']) {
                    $org['CN'] = $eventInfo['organizerName'];
                }
                $event->add('ATTENDEE', $attendee['href'], [
                    'CN' => $attendee['name'],
                ]);

                $alarm = self::firstAlarm($firstEvent);
                if ($alarm && 'EMAIL' === $alarm->ACTION?->getValue()) {
                    $event->add(clone $alarm);
                    $event->VALARM->ATTENDEE?->setValue($attendee['href']);
                }
                $message->significantChange = true;
            } else {
                // The attendee gets the updated event body
                $message->method = 'REQUEST';

                $icalMsg->METHOD = $message->method;

                // We need to find out that this change is significant. If it's
                // not, we set another variable to find if the change need to send a message.
                //
                // We do this based on the 'significantChangeHash' which is
                // some value that changes if there's a certain set of
                // properties changed in the event, or simply if there's a
                // difference in instances that the attendee is invited to.

                $oldAttendeeInstances = array_keys($attendee['oldInstances']);
                $newAttendeeInstances = array_keys($attendee['newInstances']);

                $message->significantChange =
                    'REQUEST' === $attendee['forceSend']
                    || count($oldAttendeeInstances) !== count($newAttendeeInstances)
                    || count(array_diff($oldAttendeeInstances, $newAttendeeInstances)) > 0
                    || $oldEventInfo['significantChangeHash'] !== $eventInfo['significantChangeHash'];

                $message->hasChange =
                    $message->significantChange
                    || $oldEventInfo['changeHash'] !== $eventInfo['changeHash'];

                foreach ($attendee['newInstances'] as $instanceId => $instanceInfo) {
                    if ('master' === $instanceId) {
                        // We need to find a list of events that the attendee
                        // is not a part of to add to the list of exceptions.
                        $exceptions = [];
                        foreach ($eventInfo['instances'] as $eventInstanceId => $vevent) {
                            if (!isset($attendee['newInstances'][$eventInstanceId])) {
                                $exceptions[] = (string) $eventInstanceId;
                            }
                        }
                        $exceptionsKey = serialize($exceptions);
                        if (isset($masterSources[$exceptionsKey])) {
                            $currentEvent = clone $masterSources[$exceptionsKey];
                            self::setEmailAlarmAttendee($currentEvent, $attendee['href']);
                        } else {
                            $currentEvent = clone ($eventSources['master'] ?? $eventInfo['instances']['master']);
                            self::setEmailAlarmAttendee($currentEvent, $attendee['href']);

                            // If there were exceptions, we need to add it to an
                            // existing EXDATE property, if it exists.
                            self::addExDates($currentEvent, array_map(
                                static fn (string $id) => $eventInfo['instances'][$id]->{'RECURRENCE-ID'},
                                $exceptions
                            ));

                            if (!isset($eventSources['master'])) {
                                // After the dates are read: an invalid one
                                // is the error to report.
                                self::cleanSchedulingInformation($currentEvent);
                            }
                            if ($sharesEvents) {
                                if (!isset($eventSources['master'])) {
                                    $eventSources['master'] = clone $eventInfo['instances']['master'];
                                    self::cleanSchedulingInformation($eventSources['master']);
                                    $eventSources['master']->shareChildren();
                                }
                                $currentEvent->shareChildren();
                                $masterSources[$exceptionsKey] = clone $currentEvent;
                            }
                        }
                    } else {
                        if ($sharesEvents && !isset($eventSources[$instanceId])) {
                            $eventSources[$instanceId] = clone $eventInfo['instances'][$instanceId];
                            self::removeLastReplies($eventSources[$instanceId]);
                            $eventSources[$instanceId]->shareChildren();
                        }
                        $currentEvent = clone ($eventSources[$instanceId] ?? $eventInfo['instances'][$instanceId]);
                        if (!isset($eventSources[$instanceId])) {
                            self::removeLastReplies($currentEvent);
                        }
                        self::setEmailAlarmAttendee($currentEvent, $attendee['href']);
                    }

                    $currentEvent->DTSTAMP = gmdate('Ymd\\THis\\Z');
                    $icalMsg->add($currentEvent);
                }
            }

            $message->message = $icalMsg;
            $messages[] = $message;
        }

        return $messages;
    }

    /**
     * The VTIMEZONE components of a calendar, to copy into each message.
     *
     * @return Component[]
     */
    private static function timezoneSources(VCalendar $calendar): array
    {
        $timezones = [];
        foreach ($calendar->select('VTIMEZONE') as $timezone) {
            // Not a "VTIMEZONE:x" property.
            if ($timezone instanceof Component) {
                $source = clone $timezone;
                $source->shareChildren();
                $timezones[] = $source;
            }
        }

        return $timezones;
    }

    /**
     * An EMAIL alarm is sent to the attendee who receives the message.
     */
    private static function setEmailAlarmAttendee(Component $event, string $attendee): void
    {
        $alarm = self::firstAlarm($event);
        if ($alarm && 'EMAIL' === $alarm->ACTION?->getValue()) {
            $alarm->ATTENDEE?->setValue($attendee);
        }
    }

    /**
     * Cleans up the scheduling information of the master event of a REQUEST,
     * which shouldn't be sent along.
     */
    private static function cleanSchedulingInformation(Component $event): void
    {
        if (isset($event->ORGANIZER)) {
            unset($event->ORGANIZER['SCHEDULE-FORCE-SEND']);
            unset($event->ORGANIZER['SCHEDULE-STATUS']);
        }

        foreach ($event->ATTENDEE as $attendee) {
            unset($attendee['SCHEDULE-FORCE-SEND']);
            unset($attendee['SCHEDULE-STATUS']);
            unset($attendee[self::LAST_REPLY]);

            $attendee['PARTSTAT'] ??= 'NEEDS-ACTION';
        }
    }

    /**
     * Parse an event update for an attendee.
     *
     * This function figures out if we need to send a reply to an organizer.
     *
     * @return Message[]
     *
     * @throws InvalidDataException
     */
    protected function parseEventForAttendee(VCalendar $calendar, array $eventInfo, array $oldEventInfo, string $attendee): array
    {
        if ($this->scheduleAgentServerRules && 'CLIENT' === $eventInfo['organizerScheduleAgent']) {
            return [];
        }

        // Don't bother generating messages for events that have already been
        // cancelled.
        if ('CANCELLED' === $eventInfo['status']) {
            return [];
        }

        $oldInstances =
            is_array($oldEventInfo['attendees'])
            && array_key_exists($attendee, $oldEventInfo['attendees'])
            && is_array($oldEventInfo['attendees'][$attendee])
            && array_key_exists('instances', $oldEventInfo['attendees'][$attendee])
            && is_array($oldEventInfo['attendees'][$attendee]['instances']) ?
            $oldEventInfo['attendees'][$attendee]['instances'] :
            [];

        $instances = [];
        foreach ($oldInstances as $instance) {
            $instances[$instance['id']] = [
                'id' => $instance['id'],
                'oldstatus' => $instance['partstat'],
                'newstatus' => null,
            ];
        }
        foreach ($eventInfo['attendees'][$attendee]['instances'] as $instance) {
            if (isset($instances[$instance['id']])) {
                $instances[$instance['id']]['newstatus'] = $instance['partstat'];
            } else {
                $instances[$instance['id']] = [
                    'id' => $instance['id'],
                    'oldstatus' => null,
                    'newstatus' => $instance['partstat'],
                ];
            }
        }

        // We need to also look for differences in EXDATE. If there are new
        // items in EXDATE, it means that an attendee deleted instances of an
        // event, which means we need to send DECLINED specifically for those
        // instances.
        // We only need to do that though, if the master event is not declined.
        if (isset($instances['master']) && 'DECLINED' !== $instances['master']['newstatus']) {
            $oldExdates = array_fill_keys($oldEventInfo['exdate'] ?? [], true);
            foreach ($eventInfo['exdate'] as $exDate) {
                if (!isset($oldExdates[$exDate])) {
                    if (isset($instances[$exDate])) {
                        $instances[$exDate]['newstatus'] = 'DECLINED';
                    } else {
                        $instances[$exDate] = [
                            'id' => $exDate,
                            'oldstatus' => null,
                            'newstatus' => 'DECLINED',
                        ];
                    }
                }
            }
        }

        // An instance that has gone from the new object falls back to the
        // master: the attendee has the status of the master for it, or none
        // when they are not on the master.
        foreach ($instances as $recurId => $instanceInfo) {
            if (null === $instanceInfo['newstatus']) {
                $instances[$recurId]['newstatus'] = $eventInfo['attendees'][$attendee]['instances']['master']['partstat'] ?? 'DECLINED';
            }
        }

        // Gathering a few extra properties for each instance.
        foreach ($instances as $recurId => $instanceInfo) {
            $instanceObj = $eventInfo['instances'][$recurId] ?? $oldEventInfo['instances'][$recurId] ?? null;
            if ($instanceObj) {
                $instances[$recurId]['dtstart'] = clone $instanceObj->DTSTART;
            } else {
                $instances[$recurId]['dtstart'] = $recurId;
            }
        }

        $messages = [];
        $firstEvent = null;
        $timezones = null;

        foreach ($instances as $instance) {
            if ($instance['oldstatus'] === $instance['newstatus'] && 'REPLY' !== $eventInfo['organizerForceSend']) {
                // Skip
                continue;
            }

            $message = new Message();
            $message->uid = $eventInfo['uid'];
            $message->method = 'REPLY';
            $message->component = 'VEVENT';
            $message->sender = $attendee;
            $message->senderName = $eventInfo['attendees'][$attendee]['name'];
            $message->recipient = $eventInfo['organizer'];
            $message->recipientName = $eventInfo['organizerName'];

            $icalMsg = new VCalendar();
            $icalMsg->METHOD = 'REPLY';

            $timezones ??= self::timezoneSources($calendar);
            foreach ($timezones as $timezone) {
                $icalMsg->add(clone $timezone);
            }

            $firstEvent ??= self::events($calendar)[0];

            /** @var VEvent $event */
            $event = $icalMsg->add('VEVENT', [
                'UID' => $message->uid,
            ]);

            $summary = isset($firstEvent->SUMMARY) ? $firstEvent->SUMMARY->getValue() : '';
            // Adding properties from the correct source instance
            // An instance removed from the new object is described as stored.
            $instanceObj = $eventInfo['instances'][$instance['id']] ?? $oldEventInfo['instances'][$instance['id']] ?? null;
            if ($instanceObj) {
                if (isset($instanceObj->SEQUENCE)) {
                    // The value: a property as the value of another one is
                    // only right once serialized.
                    $event->add('SEQUENCE', self::sequence($instanceObj));

                    $message->sequence = $eventInfo['sequence'];
                }
                $event->add(clone $instanceObj->DTSTART);
                if (isset($instanceObj->DTEND)) {
                    $event->add(clone $instanceObj->DTEND);
                } elseif (isset($instanceObj->DURATION)) {
                    $event->add(clone $instanceObj->DURATION);
                }
                if (isset($instanceObj->SUMMARY)) {
                    $event->add('SUMMARY', $instanceObj->SUMMARY->getValue());
                } elseif ($summary) {
                    $event->add('SUMMARY', $summary);
                }
            } else {
                // This branch of the code is reached, when a reply is
                // generated for an instance of a recurring event, through the
                // fact that the instance has disappeared by showing up in
                // EXDATE
                $dt = DateTimeParser::parse($instance['id'], $eventInfo['timezone']);
                // Treat is as a DATE field
                if (strlen((string) $instance['id']) <= 8) {
                    $event->add('DTSTART', $dt, ['VALUE' => 'DATE']);
                } else {
                    $event->add('DTSTART', $dt);
                }
                if ($summary) {
                    $event->add('SUMMARY', $summary);
                }
            }
            if ('master' !== $instance['id'] && isset($instanceObj->{'RECURRENCE-ID'})) {
                // The override's own RECURRENCE-ID: its raw value may be in
                // another time zone than the master (or floating).
                $event->add(clone $instanceObj->{'RECURRENCE-ID'});
            } elseif ('master' !== $instance['id']) {
                // An instance removed through EXDATE: its id is a raw EXDATE
                // value, in the time zone of the master.
                $dt = DateTimeParser::parse($instance['id'], $eventInfo['timezone']);
                // Treat is as a DATE field
                if (strlen((string) $instance['id']) <= 8) {
                    $event->add('RECURRENCE-ID', $dt, ['VALUE' => 'DATE']);
                } else {
                    $event->add('RECURRENCE-ID', $dt);
                }
            }
            $organizer = $event->add('ORGANIZER', $message->recipient);
            if ($message->recipientName) {
                $organizer['CN'] = $message->recipientName;
            }
            $msgAttendee = $event->add('ATTENDEE', $message->sender, [
                'PARTSTAT' => $instance['newstatus'],
            ]);
            if ($message->senderName) {
                $msgAttendee['CN'] = $message->senderName;
            }
            $message->message = $icalMsg;
            $messages[] = $message;
        }

        return $messages;
    }

    /**
     * Returns the values of an EXDATE as instance ids, which are read back in
     * the time zone of the event: a value with another TZID, or in UTC, is
     * converted to it.
     *
     * @return string[]
     */
    private static function exdateIds(Property $exDate, \DateTimeZone $timezone, Property\ICalendar\DateTime $start): array
    {
        $parts = $exDate->getParts();
        if ($exDate instanceof Property\ICalendar\DateTime && !$exDate->hasTime() && $start->hasTime()) {
            // A DATE on a DATE-TIME series is no instance of it: EventIterator
            // excludes nothing for it, so the attendee declines nothing.
            return [];
        }
        if ($exDate instanceof Property\ICalendar\DateTime && $exDate->hasTime() && !$start->hasTime()) {
            // A DATE-TIME on a DATE series: read as written, in its own time
            // zone (its TZID, UTC, or floating), a value at midnight removes
            // the all-day instance of that day, whose id is a DATE; another
            // time is no instance. Converting it to another zone would make
            // it depend on that zone, and on a midnight its DST skips.
            $ids = [];
            foreach ($parts as $part) {
                if (preg_match('/^(\d{8})T000000Z?$/D', strtoupper(trim((string) $part)), $matches)) {
                    $ids[] = $matches[1];
                }
            }

            return $ids;
        }
        if (!$exDate instanceof Property\ICalendar\DateTime || !$exDate->hasTime() || $exDate->isFloating()) {
            return $parts;
        }
        try {
            $dateTimes = $exDate->getDateTimes();
        } catch (InvalidDataException) {
            return $parts;
        }
        $format = 'UTC' === $timezone->getName() && !$start->isFloating() ? 'Ymd\\THis\\Z' : 'Ymd\\THis';

        return array_map(fn (\DateTimeImmutable $dateTime) => $dateTime->setTimezone($timezone)->format($format), $dateTimes);
    }

    /**
     * Excludes the instances of these RECURRENCE-ID properties from an event.
     *
     * An EXDATE declares the type of its values, and holds them as instants in
     * the time zone of DTSTART: a RECURRENCE-ID may be written in another one.
     *
     * @param Property\ICalendar\DateTime[] $recurrenceIds
     */
    private static function addExDates(VEvent $event, array $recurrenceIds): void
    {
        $dates = [];
        $times = [];
        $timeZone = $event->DTSTART->getDateTime()->getTimezone();
        foreach ($recurrenceIds as $recurrenceId) {
            if ($recurrenceId->hasTime()) {
                $times[] = $recurrenceId->getDateTime()->setTimezone($timeZone);
            } else {
                $dates[] = $recurrenceId->getValue();
            }
        }

        foreach ([[$dates, ['VALUE' => 'DATE']], [$times, []]] as [$values, $parameters]) {
            if (!$values) {
                continue;
            }
            $existing = $event->EXDATE;
            $exDate = $event->add('EXDATE', $values, $parameters);
            if (isset($exDate['TZID'])) {
                // The name of the VTIMEZONE, which PHP may know by another one.
                $exDate['TZID'] = (string) $event->DTSTART['TZID'];
            }
            // Added to an existing property of the same form.
            if ($existing instanceof Property\ICalendar\DateTime && $existing->hasTime() === $exDate->hasTime()
                && (string) $existing['TZID'] === (string) $exDate['TZID']) {
                $existing->setParts(array_merge($existing->getParts(), $exDate->getParts()));
                $event->remove($exDate);
            }
        }
    }

    /**
     * Returns attendee information and information about instances of an
     * event.
     *
     * Returns an array with the following keys:
     *
     * 1. uid
     * 2. organizer
     * 3. organizerName
     * 4. organizerScheduleAgent
     * 5. organizerForceSend
     * 6. instances
     * 7. attendees
     * 8. sequence
     * 9. exdate
     * 10. timezone - strictly the timezone on which the recurrence rule is
     *                based on.
     * 11. significantChangeHash
     * 12. status
     *
     * @throws ITipException
     * @throws SameOrganizerForAllComponentsException
     */
    protected function parseEventInfo(VCalendar $calendar): array
    {
        $uid = null;
        $organizer = null;
        $organizerName = null;
        $organizerForceSend = null;
        $sequence = null;
        $timezone = null;
        $status = null;
        $organizerScheduleAgent = 'SERVER';

        $changeHash = '';
        // Now we need to collect a list of attendees, and which instances they
        // are a part of.
        $attendees = [];

        $instances = [];
        $exdateLists = [];

        $significantChangeEventProperties = [];

        foreach (self::events($calendar) as $vevent) {
            $eventSignificantChangeHash = '';
            $rrule = [];

            if (!isset($vevent->UID)) {
                throw new ITipException('An event MUST have a UID property.');
            }
            if (is_null($uid)) {
                $uid = $vevent->UID->getValue();
            } else {
                if ($uid !== $vevent->UID->getValue()) {
                    throw new ITipException('If a calendar contained more than one event, they must have the same UID.');
                }
            }

            if (!isset($vevent->DTSTART)) {
                throw new ITipException('An event MUST have a DTSTART property.');
            }
            // VALUE=TEXT or VALUE=PERIOD gives DTSTART another class.
            if (!$vevent->DTSTART instanceof Property\ICalendar\DateTime) {
                throw new ITipException('The DTSTART of an event MUST be a DATE or DATE-TIME value.');
            }

            if (isset($vevent->ORGANIZER)) {
                if (is_null($organizer)) {
                    $organizer = self::normalizedAddress($vevent->ORGANIZER);
                    $organizerName = $vevent->ORGANIZER['CN'] ?? null;
                } else {
                    if (strtoupper($organizer) !== strtoupper(self::normalizedAddress($vevent->ORGANIZER))) {
                        throw new SameOrganizerForAllComponentsException('Every instance of the event must have the same organizer.');
                    }
                }
                $organizerForceSend =
                    isset($vevent->ORGANIZER['SCHEDULE-FORCE-SEND']) ?
                        strtoupper($vevent->ORGANIZER['SCHEDULE-FORCE-SEND']) :
                        null;
                $organizerScheduleAgent =
                    isset($vevent->ORGANIZER['SCHEDULE-AGENT']) ?
                        strtoupper((string) $vevent->ORGANIZER['SCHEDULE-AGENT']) :
                        'SERVER';
            }
            if (is_null($sequence) && isset($vevent->SEQUENCE)) {
                // An integer whatever the value type: VALUE=TEXT gives a
                // string, and one that is not a number counts as 0, the
                // default sequence, instead of a TypeError.
                $sequence = (int) $vevent->SEQUENCE->getValue();
            }
            $recurId = isset($vevent->{'RECURRENCE-ID'}) ? $vevent->{'RECURRENCE-ID'}->getValue() : 'master';
            if (is_null($timezone)) {
                if ('master' === $recurId) {
                    $timezone = $vevent->DTSTART->getDateTime()->getTimeZone();
                } else {
                    $timezone = self::recurrenceId($vevent)->getTimeZone();
                }
            }

            // The ids of this event's EXDATE lines. Those of every event are
            // merged and sorted once, after the loop: merging them into the
            // list gathered so far for each event is quadratic in the number
            // of events.
            $eventExdate = [];
            if (isset($vevent->EXDATE)) {
                $eventExdateLists = [];
                foreach ($vevent->select('EXDATE') as $val) {
                    $eventExdateLists[] = self::exdateIds($val, $timezone, $vevent->DTSTART);
                }
                $eventExdate = array_merge(...$eventExdateLists);
                sort($eventExdate);
                $exdateLists[] = $eventExdate;
            }
            if (isset($vevent->RRULE)) {
                foreach ($vevent->select('RRULE') as $rr) {
                    foreach ($rr->getParts() as $key => $val) {
                        // COUNT and INTERVAL are 1*DIGIT (RFC 5545 section
                        // 3.3.10): 05 is 5. No cast to int, which would
                        // saturate a very large value.
                        if (('COUNT' === $key || 'INTERVAL' === $key) && is_string($val)) {
                            $val = preg_replace('/^0+(?=\d)/', '', $val);
                        }
                        // ignore default values (https://github.com/sabre-io/vobject/issues/126)
                        if ('INTERVAL' === $key && '1' === (string) $val) {
                            continue;
                        }
                        // The values of a list part form a set: their
                        // order and repetitions do not change the rule.
                        //
                        // A number may be written in several ways (5, 05, +5).
                        if (str_starts_with((string) $key, 'BY')) {
                            $val = array_map(
                                static fn ($item) => preg_replace('/^(-?)\+?0*(\d)/', '$1$2', (string) $item),
                                (array) $val
                            );
                        }
                        if (is_array($val)) {
                            $val = array_unique($val);
                            sort($val, SORT_STRING);
                            $val = implode(',', $val);
                        }
                        $rrule[] = "$key=$val";
                    }
                }
                sort($rrule);
            }
            if (isset($vevent->STATUS)) {
                $status = strtoupper((string) $vevent->STATUS->getValue());
            }

            $instances[$recurId] = $vevent;

            if (isset($vevent->ATTENDEE)) {
                foreach ($vevent->ATTENDEE as $attendee) {
                    if (!$attendee instanceof Property\ICalendar\CalAddress) {
                        // Not an address (e.g. ATTENDEE;VALUE=PERIOD): there
                        // is nobody to schedule.
                        continue;
                    }
                    if ($this->scheduleAgentServerRules
                        && isset($attendee['SCHEDULE-AGENT'])
                        && 'CLIENT' === strtoupper((string) $attendee['SCHEDULE-AGENT']->getValue())
                    ) {
                        continue;
                    }
                    $partStat =
                        isset($attendee['PARTSTAT']) ?
                            strtoupper($attendee['PARTSTAT']) :
                            'NEEDS-ACTION';
                    // An empty value is no status (RFC 5545 section 3.2.12): the
                    // default applies, and it is not a response.
                    if ('' === $partStat) {
                        $partStat = 'NEEDS-ACTION';
                    }

                    $forceSend =
                        isset($attendee['SCHEDULE-FORCE-SEND']) ?
                            strtoupper($attendee['SCHEDULE-FORCE-SEND']) :
                            null;

                    $href = $attendee->getNormalizedValue();
                    if (isset($attendees[$href])) {
                        $attendees[$href]['instances'][$recurId] = [
                            'id' => $recurId,
                            'partstat' => $partStat,
                            'forceSend' => $forceSend,
                        ];
                    } else {
                        $attendees[$href] = [
                            'href' => $href,
                            'instances' => [
                                $recurId => [
                                    'id' => $recurId,
                                    'partstat' => $partStat,
                                ],
                            ],
                            'name' => isset($attendee['CN']) ? (string) $attendee['CN'] : null,
                            'forceSend' => $forceSend,
                        ];
                    }
                }
            }

            foreach ($this->significantChangeProperties as $prop) {
                // @phpstan-ignore property.dynamicName
                if (isset($vevent->{$prop})) {
                    $propertyValues = $vevent->select($prop);

                    $eventSignificantChangeHash .= $prop.':';

                    if ('EXDATE' === $prop) {
                        $eventSignificantChangeHash .= implode(',', $eventExdate).';';
                    } elseif ('RRULE' === $prop) {
                        $eventSignificantChangeHash .= implode(',', $rrule).';';
                    } else {
                        foreach ($propertyValues as $val) {
                            $eventSignificantChangeHash .= $val->getValue().';';
                        }
                    }
                }
            }

            foreach ($this->changeProperties as $prop) {
                // @phpstan-ignore property.dynamicName
                if (isset($vevent->{$prop})) {
                    $propertyValues = $vevent->select($prop);

                    $changeHash .= $prop.':';

                    foreach ($propertyValues as $val) {
                        $changeHash .= $val->getValue().';';
                    }
                }
            }

            $significantChangeEventProperties[] = $eventSignificantChangeHash;
        }

        $exdate = array_values(array_unique(array_merge([], ...$exdateLists)));
        sort($exdate);

        asort($significantChangeEventProperties);

        $significantChangeHash = implode('', $significantChangeEventProperties);
        $significantChangeHash = md5($significantChangeHash);
        $changeHash = md5($changeHash);

        return compact(
            'uid',
            'organizer',
            'organizerName',
            'organizerScheduleAgent',
            'organizerForceSend',
            'instances',
            'attendees',
            'sequence',
            'exdate',
            'timezone',
            'significantChangeHash',
            'changeHash',
            'status'
        );
    }

    /**
     * Returns the instant of the RECURRENCE-ID of a component, or null if it
     * has none.
     *
     * @throws InvalidDataException if the RECURRENCE-ID is not a date or date-time
     */
    private static function recurrenceId(Component $component): ?\DateTimeImmutable
    {
        if (!isset($component->{'RECURRENCE-ID'})) {
            return null;
        }
        $recurrenceId = $component->{'RECURRENCE-ID'};
        $dateTime = $recurrenceId instanceof Property\ICalendar\DateTime ? $recurrenceId->getDateTime() : null;
        if (!$dateTime) {
            throw new InvalidDataException('RECURRENCE-ID must be a date or date-time value');
        }

        return $dateTime;
    }

    /**
     * An organizer message (REQUEST or CANCEL) may only change a stored copy
     * that its sender organizes: otherwise anyone knowing the UID of an event
     * could rewrite or cancel someone else's copy of it.
     *
     * The message cannot authorize an organizer change by itself: its sender
     * writes its ATTENDEE list too. A REQUEST may only take the event over
     * from the stored organizers the caller listed in
     * Message::$authorizedFormerOrganizers.
     *
     * @throws ITipException
     */
    private function assertSenderOrganizesExistingObject(Message $itipMessage, VCalendar $existingObject): void
    {
        $sender = self::normalizedAddressString($itipMessage->sender);
        if (self::isBlankAddress($sender)) {
            throw new ITipException('The '.$itipMessage->method.' has no sender.');
        }
        // The stored copy is found by UID alone: a task or journal sharing
        // the UID would be replaced by the event (or lose its other
        // components), with no organizer to check.
        $storedEvents = self::events($existingObject);
        if (!$storedEvents) {
            throw new ITipException('The stored object of a '.$itipMessage->method.' is not an event.');
        }
        foreach ($existingObject->getComponents() as $component) {
            if ('VEVENT' !== $component->name && 'VTIMEZONE' !== $component->name) {
                throw new ITipException('The stored object of a '.$itipMessage->method.' holds a '.$component->name.' besides its events.');
            }
        }
        $acceptedOrganizers = [$sender];
        if ('REQUEST' === $itipMessage->method) {
            foreach ($itipMessage->authorizedFormerOrganizers as $formerOrganizer) {
                $formerOrganizer = self::normalizedAddressString($formerOrganizer);
                if (!self::isBlankAddress($formerOrganizer)) {
                    $acceptedOrganizers[] = $formerOrganizer;
                }
            }
        }
        foreach ($storedEvents as $vevent) {
            if (!isset($vevent->ORGANIZER) || !self::hasOnlyOrganizers($vevent, $acceptedOrganizers)) {
                throw new ITipException('The sender of a '.$itipMessage->method.' is not the organizer of the stored event.');
            }
        }
        foreach (self::events($itipMessage->message) as $vevent) {
            if (!self::hasOnlyOrganizers($vevent, [$sender])) {
                throw new ITipException('The ORGANIZER of the '.$itipMessage->method.' is not its sender.');
            }
        }
    }

    /**
     * Whether each ORGANIZER of an event is one of these addresses: an event
     * should have one at most, but a second one would be stored unchecked. A
     * component of that name is not an address.
     *
     * @param string[] $addresses normalized
     */
    private static function hasOnlyOrganizers(Component $vevent, array $addresses): bool
    {
        foreach ($vevent->select('ORGANIZER') as $organizer) {
            if (!$organizer instanceof Property
                || !in_array(self::normalizedAddressString((string) $organizer->getValue()), $addresses, true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * An event stored with two organizers could not be updated by either.
     *
     * @throws ITipException when an event has several ORGANIZERs that differ,
     *                       or a component of that name
     */
    private static function assertOneOrganizer(VCalendar $calendar): void
    {
        foreach (self::events($calendar) as $vevent) {
            $organizer = $vevent->ORGANIZER;
            if ($organizer && !$organizer instanceof Property) {
                throw new ITipException('The ORGANIZER of an event of the REQUEST is not a property.');
            }
            if ($organizer && !self::hasOnlyOrganizers($vevent, [self::normalizedAddressString((string) $organizer->getValue())])) {
                throw new ITipException('An event of the REQUEST has several ORGANIZERs.');
            }
        }
    }

    /**
     * An organizer message (REQUEST or CANCEL) may not replace what a later
     * one stored (RFC 5546 section 2.1.5): sent again, an earlier message of
     * the organizer would bring back the event as it was.
     *
     * A lower SEQUENCE is accepted with a later DTSTAMP, which a message sent
     * again cannot have: the clients of the attendees may raise the SEQUENCE
     * of their copy, and those of the organizer may lower theirs. A message
     * is as recent as the last DTSTAMP of its events.
     *
     * A stored event without a usable DTSTAMP (see storedDtStamp()) does not
     * refuse a dated message: its SEQUENCE alone, which may be a forged one,
     * would refuse all the later messages of the organizer.
     *
     * @throws ITipException
     */
    private function assertNotOlderThanExistingObject(Message $itipMessage, VCalendar $existingObject): void
    {
        $receivedEvents = self::events($itipMessage->message);
        $sent = self::lastDtStamp($receivedEvents);
        $storedEvents = self::events($existingObject);
        $stamps = array_map(self::storedDtStamp(...), $storedEvents);
        if (null !== $sent && !in_array(null, $stamps, true) && ([] === $stamps || $sent > max($stamps))) {
            // Later than all that is stored.
            return;
        }

        $received = self::eventsByInstance($receivedEvents);
        $stored = self::eventsByInstance($storedEvents);
        foreach ($storedEvents as $index => $vevent) {
            $instance = self::instanceKey($vevent);
            if (isset($received[$instance])) {
                // The same event: its SEQUENCE tells the older one too.
                $sameEvent = true;
                $changes = [$received[$instance]];
            } else {
                // The master replaces or cancels the overrides too, and an
                // override changes an instance of the master.
                $sameEvent = false;
                $changes = isset($received['master']) ? [$received['master']] : [];
                if ($vevent === ($stored['master'] ?? null)) {
                    $changes = array_diff_key($received, $stored);
                }
            }
            $order = null === $sent || null === $stamps[$index] ? null : $sent <=> $stamps[$index];
            $storedSequence = self::sequence($vevent) ?? 0;
            foreach ($changes as $change) {
                // Without one, the default: Message::$sequence may be the
                // one of another event of the message, or of the transport,
                // and is not the one stored.
                $sequence = self::sequence($change) ?? 0;
                if ($sequence > $storedSequence) {
                    continue;
                }
                if (-1 === $order || ($sameEvent && $sequence < $storedSequence && (null === $sent || 0 === $order))) {
                    throw new ITipException('The '.$itipMessage->method.' is older than the stored event.');
                }
            }
        }
    }

    /**
     * Gives an event the SEQUENCE and the DTSTAMP of the CANCEL of the event,
     * or of one of its instances, for assertNotOlderThanExistingObject() to
     * refuse the messages sent before it. It does not lower the stored ones.
     *
     * The SEQUENCE is the one that check reads, not Message::$sequence: the
     * same CANCEL sent again would otherwise be older than itself.
     *
     * @param array<int|string, int> $receivedSequences the SEQUENCE of each instance of the CANCEL
     * @param int                    $lastSequence      the highest SEQUENCE of the CANCEL, for an event it does not name
     */
    private static function recordCancel(Component $vevent, array $receivedSequences, int $lastSequence, ?string $sent): void
    {
        $sequence = $receivedSequences[self::instanceKey($vevent)] ?? $lastSequence;
        $vevent->SEQUENCE = max(0, self::sequence($vevent) ?? 0, $sequence);
        if (null !== $sent && $sent > self::storedDtStamp($vevent)) {
            self::setDtStamp($vevent, $sent);
        }
    }

    /**
     * The last DTSTAMP of the events of a message, or null if none has a valid
     * one. A message was not sent in the future: past the margin, the current
     * time.
     *
     * @param Component[] $events
     */
    private static function lastDtStamp(array $events): ?string
    {
        $last = array_reduce($events, static fn (?string $last, Component $vevent) => max($last, self::dtStamp($vevent)));

        return self::isInTheFuture($last) ? gmdate('Ymd\\THis\\Z') : $last;
    }

    /**
     * The first event of each instance, by timestamp, 'master' for the master.
     *
     * @param Component[] $events
     *
     * @return array<int|string, Component>
     */
    private static function eventsByInstance(array $events): array
    {
        $byInstance = [];
        foreach ($events as $vevent) {
            $byInstance[self::instanceKey($vevent)] ??= $vevent;
        }

        return $byInstance;
    }

    /**
     * The SEQUENCE of the first event of each instance, 0 (the default)
     * without one.
     *
     * @param Component[] $events
     *
     * @return array<int|string, int>
     */
    private static function sequencesByInstance(array $events): array
    {
        return array_map(static fn (Component $vevent): int => self::sequence($vevent) ?? 0, self::eventsByInstance($events));
    }

    /**
     * The highest SEQUENCE of a list of events, 0 (the default) without one.
     *
     * @param Component[] $events
     */
    private static function lastSequence(array $events): int
    {
        return array_reduce($events, static fn (int $last, Component $vevent): int => max($last, self::sequence($vevent) ?? 0), 0);
    }

    /**
     * The timestamp of the RECURRENCE-ID of an event, 'master' without one,
     * 'invalid' when it is not a date.
     */
    private static function instanceKey(Component $vevent): int|string
    {
        try {
            return self::recurrenceId($vevent)?->getTimestamp() ?? 'master';
        } catch (InvalidDataException) {
            return 'invalid';
        }
    }

    /**
     * The DTSTAMP of an event, a UTC date-time (RFC 5545 section 3.8.7.2)
     * whose text sorts as its instant, or null if it is not one.
     */
    private static function dtStamp(Component $vevent): ?string
    {
        $dtStamp = $vevent->DTSTAMP;

        return $dtStamp instanceof Property ? self::utcDateTime((string) $dtStamp->getValue()) : null;
    }

    /**
     * The value if it is a UTC date-time, or null.
     */
    private static function utcDateTime(string $value): ?string
    {
        return preg_match('/^\d{8}T\d{6}Z$/D', $value) && DateTimeParser::isDateTime($value) ? $value : null;
    }

    /**
     * The DTSTAMP of a stored event, or null if it cannot be the date of a
     * message: not valid, or in the future.
     */
    private static function storedDtStamp(Component $vevent): ?string
    {
        $dtStamp = self::dtStamp($vevent);

        return self::isInTheFuture($dtStamp) ? null : $dtStamp;
    }

    /**
     * Whether a DTSTAMP is past the margin left to the clock of the sender.
     */
    private static function isInTheFuture(?string $dtStamp): bool
    {
        return null !== $dtStamp && $dtStamp > gmdate('Ymd\\THis\\Z', time() + self::DTSTAMP_MARGIN);
    }

    /**
     * Replaces the DTSTAMP of a component of a REQUEST by the current time when
     * it is not usable, for assertNotOlderThanExistingObject() to order it with
     * the next messages: one in the future would become usable later.
     */
    private static function normalizeDtStamp(Component $component): void
    {
        if ('VEVENT' === $component->name && isset($component->DTSTAMP) && null === self::storedDtStamp($component)) {
            self::setDtStamp($component, gmdate('Ymd\\THis\\Z'));
        }
    }

    /**
     * Sets the DTSTAMP of an event, which keeps its place among the properties.
     */
    private static function setDtStamp(Component $vevent, string $value): void
    {
        $dtStamp = $vevent->DTSTAMP;
        // VALUE=TEXT gives it another class, and a TZID would remain.
        if ($dtStamp instanceof Property\ICalendar\DateTime && [] === $dtStamp->parameters()) {
            $dtStamp->setValue($value);
        } else {
            $vevent->DTSTAMP = $value;
        }
    }

    /**
     * The SEQUENCE of an event, or null if it has none. One that is not a
     * number counts as 0, the default.
     */
    private static function sequence(Component $vevent): ?int
    {
        $sequence = $vevent->SEQUENCE;

        return $sequence instanceof Property ? (int) $sequence->getValue() : null;
    }

    /**
     * The replied instances without those a later message was already applied
     * to (RFC 5546 section 2.1.5): sent again, an earlier REPLY of an attendee
     * would bring back their former answer.
     *
     * A REPLY is older than the last one applied to the same ATTENDEE, unless
     * it answers a later SEQUENCE of the event: the clocks of the clients of an
     * attendee may differ. It is older than the event when it answers a lower
     * SEQUENCE of it, or was applied already before the event changed. A lower
     * SEQUENCE alone does not tell, as clients may raise the one of the
     * organizer's copy. Nor is a REPLY without a DTSTAMP refused.
     *
     * @param array<int|string, array{partstat: string, recurIdDateTime: ?\DateTimeImmutable, sequence: ?int}> $instances keyed by RECURRENCE-ID timestamp, 'master' for the master
     *
     * @return array<int|string, array{partstat: string, recurIdDateTime: ?\DateTimeImmutable, sequence: ?int}>
     *
     * @throws ITipException when none is left
     */
    private static function withoutOlderReplies(array $instances, ?string $sent, string $sender, VCalendar $existingObject): array
    {
        if (null === $sent || [] === $instances) {
            return $instances;
        }
        $stored = self::eventsByInstance(self::events($existingObject));
        $kept = [];
        foreach ($instances as $recurIdTimestamp => $instance) {
            // An instance not overridden yet has the SEQUENCE of the master,
            // but the REPLY to the master is not one to this instance.
            $vevent = $stored[$recurIdTimestamp] ?? $stored['master'] ?? null;
            if (!$vevent) {
                $kept[$recurIdTimestamp] = $instance;
                continue;
            }
            $sequence = $instance['sequence'];
            $storedSequence = self::sequence($vevent) ?? 0;
            [$lastSent, $lastSequence] = isset($stored[$recurIdTimestamp])
                ? self::lastReply($vevent, $sender, $recurIdTimestamp)
                : [null, null];
            // The revision answered tells first, then the date. A SEQUENCE
            // above the one of the event is the one of the attendee's copy,
            // which their client raised.
            $order = 0;
            if (null !== $sequence && null !== $lastSequence && max($sequence, $lastSequence) <= $storedSequence) {
                $order = $sequence <=> $lastSequence;
            }
            $isOlder = null !== $lastSent && (-1 === $order || (0 === $order && $sent < $lastSent));
            if (!$isOlder && ($sent === $lastSent || (null !== $sequence && $sequence < $storedSequence))) {
                $isOlder = $sent < (self::storedDtStamp($vevent) ?? '')
                    || ($sent === $lastSent && null !== $sequence && $sequence < $storedSequence);
            }
            if (!$isOlder) {
                $kept[$recurIdTimestamp] = $instance;
            }
        }
        if ([] === $kept) {
            throw new ITipException('The REPLY is older than the stored event.');
        }

        return $kept;
    }

    /**
     * The DTSTAMP of a REPLY, or null without a valid one. It is at most the
     * current time: the clock of one client of an attendee, when ahead, would
     * refuse their next answers from another one.
     */
    private static function replyDate(Message $itipMessage): ?string
    {
        $sent = self::lastDtStamp(self::events($itipMessage->message));

        return null === $sent ? null : min($sent, gmdate('Ymd\\THis\\Z'));
    }

    /**
     * The DTSTAMP and the SEQUENCE of the last REPLY to this instance applied
     * to the ATTENDEE of this address, null when not known.
     *
     * An override the client of the organizer copied from the master holds the
     * REPLY to the series, which is not one to this instance.
     *
     * @return array{0: ?string, 1: ?int}
     */
    private static function lastReply(Component $vevent, string $address, int|string $instance): array
    {
        foreach ($vevent->select('ATTENDEE') as $attendee) {
            if ($attendee instanceof Property && self::isSameAddress($attendee, $address)) {
                // The first one, which processMessageReply() updates.
                $parts = explode('/', (string) $attendee[self::LAST_REPLY]);
                $date = self::utcDateTime($parts[0]);
                if (3 !== count($parts) || (string) $instance !== $parts[2] || null === $date || self::isInTheFuture($date)) {
                    break;
                }

                return [$date, '' === $parts[1] ? null : (int) $parts[1]];
            }
        }

        return [null, null];
    }

    /**
     * Keeps on an ATTENDEE what tells the REPLY applied to it, for
     * withoutOlderReplies() to refuse those sent before it.
     */
    private static function recordReply(Property $attendee, ?string $sent, ?int $sequence, int|string $instance): void
    {
        if (null === $sent) {
            if (!isset($attendee[self::LAST_REPLY])) {
                return;
            }
            // The REPLY before this one must not come back.
            $sent = gmdate('Ymd\\THis\\Z');
        }
        $attendee[self::LAST_REPLY] = $sent.'/'.$sequence.'/'.$instance;
    }

    /**
     * Removes what recordReply() keeps.
     */
    private static function removeLastReplies(Component $vevent): void
    {
        foreach ($vevent->select('ATTENDEE') as $attendee) {
            if ($attendee instanceof Property) {
                unset($attendee[self::LAST_REPLY]);
            }
        }
    }

    /**
     * A REPLY may only change the PARTSTAT of an attendee of the organizer's
     * copy: an instance not overridden yet is checked against the master,
     * whose attendees its expansion carries.
     *
     * @param array<int|string> $recurIdTimestamps the replied instances, 'master' for the master
     *
     * @throws ITipException
     * @throws InvalidDataException
     */
    private function assertSenderAttendsRepliedInstances(Message $itipMessage, VCalendar $existingObject, array $recurIdTimestamps): void
    {
        $stored = [];
        foreach (self::events($existingObject) as $vevent) {
            $recurrenceId = self::recurrenceId($vevent);
            // The first event of each date, the one processMessageReply() updates.
            $stored[$recurrenceId ? $recurrenceId->getTimestamp() : 'master'] ??= $vevent;
        }
        // Once for the master, which stands for every instance not overridden.
        $checkedMaster = false;
        foreach ($recurIdTimestamps as $recurIdTimestamp) {
            $vevent = $stored[$recurIdTimestamp] ?? $stored['master'] ?? null;
            if (!$vevent) {
                // Nothing to update for this instance.
                continue;
            }
            if ($vevent === ($stored['master'] ?? null)) {
                if ($checkedMaster) {
                    continue;
                }
                $checkedMaster = true;
            }
            $attendeeFound = false;
            foreach ($vevent->select('ATTENDEE') as $attendee) {
                if ($attendee instanceof Property && self::isSameAddress($attendee, $itipMessage->sender)) {
                    $attendeeFound = true;
                    break;
                }
            }
            if (!$attendeeFound) {
                throw new ITipException('The sender of the REPLY is not an attendee of the event.');
            }
        }
    }

    /**
     * Whether an ORGANIZER or ATTENDEE property holds this address. A blank
     * one is not even the same as another blank one.
     */
    private static function isSameAddress(Property $property, string $address): bool
    {
        $address = self::normalizedAddressString($address);

        return !self::isBlankAddress($address) && self::normalizedAddressString((string) $property->getValue()) === $address;
    }

    /**
     * Whether a normalized address is a bare scheme, as a blank one becomes:
     * it names nobody.
     */
    private static function isBlankAddress(string $normalizedAddress): bool
    {
        return str_ends_with($normalizedAddress, ':');
    }

    /**
     * Normalizes a calendar address for comparison: a missing scheme is
     * taken as mailto:, the scheme is lowercased and so is a mailto: address,
     * as CalAddress::getNormalizedValue() does.
     */
    private static function normalizedAddressString(string $address): string
    {
        $address = trim($address);
        if (!strpos($address, ':')) {
            $address = 'mailto:'.$address;
        }
        [$scheme, $rest] = explode(':', $address, 2);
        $scheme = strtolower($scheme);
        if ('mailto' === $scheme) {
            $rest = strtolower($rest);
        }

        return $scheme.':'.$rest;
    }

    /**
     * Returns the normalized address of an ORGANIZER or ATTENDEE property.
     *
     * Only a CAL-ADDRESS value can be normalized. Any other value type is
     * returned as is.
     */
    private static function normalizedAddress(Property $property): string
    {
        if ($property instanceof Property\ICalendar\CalAddress) {
            return $property->getNormalizedValue();
        }

        return (string) $property->getValue();
    }

    /**
     * The first VALARM component of an event: select() also returns the
     * properties named VALARM (a "VALARM:x" line), which are not alarms.
     */
    private static function firstAlarm(Component $event): ?Component
    {
        foreach ($event->select('VALARM') as $alarm) {
            if ($alarm instanceof Component) {
                return $alarm;
            }
        }

        return null;
    }

    /**
     * Whether a component of the calendar, at any level, has the name of an
     * iCalendar property ("BEGIN:RRULE").
     */
    private static function hasComponentNamedAsAProperty(Component $component): bool
    {
        foreach ($component->getComponents() as $child) {
            if (self::isNamedAsAProperty($child) || self::hasComponentNamedAsAProperty($child)) {
                return true;
            }
        }

        return false;
    }

    private static function isNamedAsAProperty(Component $component): bool
    {
        return isset(VCalendar::$propertyMap[strtoupper($component->name)]);
    }

    /**
     * The calendar, or a copy without its components that have the name of a
     * property when it has some, nor the events whose RECURRENCE-ID is one.
     */
    private static function withoutComponentsNamedAsProperties(VCalendar $calendar): VCalendar
    {
        if (!self::hasComponentNamedAsAProperty($calendar)) {
            return $calendar;
        }
        $calendar = clone $calendar;
        self::removeComponentsNamedAsProperties($calendar);

        return $calendar;
    }

    private static function removeComponentsNamedAsProperties(Component $component): void
    {
        $removed = [];
        foreach ($component->getComponents() as $child) {
            if (self::isNamedAsAProperty($child)) {
                $removed[] = $child;
            } elseif ($child->select('RECURRENCE-ID') && !$child->firstProperty('RECURRENCE-ID')) {
                // Without it, an exception would be taken for the master:
                // which instance it is about is not known.
                $removed[] = $child;
            } else {
                self::removeComponentsNamedAsProperties($child);
            }
        }
        $component->removeChildren($removed);
    }

    /**
     * The VEVENT components of a calendar: select() also returns the
     * properties named VEVENT (a "VEVENT:x" line), which are not events.
     *
     * @return Component[]
     */
    private static function events(Component $calendar): array
    {
        return array_values(array_filter(
            $calendar->select('VEVENT'),
            static fn ($node) => $node instanceof Component
        ));
    }
}
