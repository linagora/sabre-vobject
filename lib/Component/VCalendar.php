<?php

namespace Sabre\VObject\Component;

use Sabre\VObject;
use Sabre\VObject\Component;
use Sabre\VObject\InvalidDataException;
use Sabre\VObject\Property;
use Sabre\VObject\Recur\EventIterator;
use Sabre\VObject\Recur\NoInstancesException;

/**
 * The VCalendar component.
 *
 * This component adds functionality to a component, specific for a VCALENDAR.
 *
 * @copyright Copyright (C) fruux GmbH (https://fruux.com/)
 * @author Evert Pot (http://evertpot.com/)
 * @license http://sabre.io/license/ Modified BSD License
 *
 * @property VEvent VEVENT
 * @property VJournal VJOURNAL
 * @property Property\Text ORG
 * @property Property\FlatText METHOD
 */
class VCalendar extends VObject\Document
{
    /**
     * The default name for this component.
     *
     * This should be 'VCALENDAR' or 'VCARD'.
     */
    public static ?string $defaultName = 'VCALENDAR';

    /**
     * This is a list of components, and which classes they should map to.
     */
    public static array $componentMap = [
        'VCALENDAR' => self::class,
        'VALARM' => VAlarm::class,
        'VEVENT' => VEvent::class,
        'VFREEBUSY' => VFreeBusy::class,
        'VAVAILABILITY' => VAvailability::class,
        'AVAILABLE' => Available::class,
        'VJOURNAL' => VJournal::class,
        'VTIMEZONE' => VTimeZone::class,
        'VTODO' => VTodo::class,
    ];

    /**
     * List of value-types, and which classes they map to.
     */
    public static array $valueMap = [
        'BINARY' => Property\Binary::class,
        'BOOLEAN' => Property\Boolean::class,
        'CAL-ADDRESS' => Property\ICalendar\CalAddress::class,
        'DATE' => Property\ICalendar\Date::class,
        'DATE-TIME' => Property\ICalendar\DateTime::class,
        'DURATION' => Property\ICalendar\Duration::class,
        'FLOAT' => Property\FloatValue::class,
        'INTEGER' => Property\IntegerValue::class,
        'PERIOD' => Property\ICalendar\Period::class,
        'RECUR' => Property\ICalendar\Recur::class,
        'TEXT' => Property\Text::class,
        'TIME' => Property\Time::class,
        'UNKNOWN' => Property\Unknown::class, // jCard / jCal-only.
        'URI' => Property\Uri::class,
        'UTC-OFFSET' => Property\UtcOffset::class,
    ];

    /**
     * Value types RFC 5545 allows (section 3.8) for the properties that the
     * read paths (expansion, time-range queries, free-busy) interpret.
     */
    public static array $allowedPropertyClasses = [
        'COMPLETED' => [Property\ICalendar\DateTime::class],
        'CREATED' => [Property\ICalendar\DateTime::class],
        'DTEND' => [Property\ICalendar\DateTime::class],
        'DTSTAMP' => [Property\ICalendar\DateTime::class],
        'DTSTART' => [Property\ICalendar\DateTime::class],
        'DUE' => [Property\ICalendar\DateTime::class],
        'DURATION' => [Property\ICalendar\Duration::class],
        'EXDATE' => [Property\ICalendar\DateTime::class],
        'EXRULE' => [Property\ICalendar\Recur::class],
        'LAST-MODIFIED' => [Property\ICalendar\DateTime::class],
        'RDATE' => [Property\ICalendar\DateTime::class, Property\ICalendar\Period::class],
        'RECURRENCE-ID' => [Property\ICalendar\DateTime::class],
        'RRULE' => [Property\ICalendar\Recur::class],
        'TRIGGER' => [Property\ICalendar\Duration::class, Property\ICalendar\DateTime::class],
    ];

    /**
     * List of properties, and which classes they map to.
     */
    public static array $propertyMap = [
        // Calendar properties
        'CALSCALE' => Property\FlatText::class,
        'METHOD' => Property\FlatText::class,
        'PRODID' => Property\FlatText::class,
        'VERSION' => Property\FlatText::class,

        // Component properties
        'ATTACH' => Property\Uri::class,
        'CATEGORIES' => Property\Text::class,
        'CLASS' => Property\FlatText::class,
        'COMMENT' => Property\FlatText::class,
        'DESCRIPTION' => Property\FlatText::class,
        'GEO' => Property\FloatValue::class,
        'LOCATION' => Property\FlatText::class,
        'PERCENT-COMPLETE' => Property\IntegerValue::class,
        'PRIORITY' => Property\IntegerValue::class,
        'RESOURCES' => Property\Text::class,
        'STATUS' => Property\FlatText::class,
        'SUMMARY' => Property\FlatText::class,

        // Date and Time Component Properties
        'COMPLETED' => Property\ICalendar\DateTime::class,
        'DTEND' => Property\ICalendar\DateTime::class,
        'DUE' => Property\ICalendar\DateTime::class,
        'DTSTART' => Property\ICalendar\DateTime::class,
        'DURATION' => Property\ICalendar\Duration::class,
        'FREEBUSY' => Property\ICalendar\Period::class,
        'TRANSP' => Property\FlatText::class,

        // Time Zone Component Properties
        'TZID' => Property\FlatText::class,
        'TZNAME' => Property\FlatText::class,
        'TZOFFSETFROM' => Property\UtcOffset::class,
        'TZOFFSETTO' => Property\UtcOffset::class,
        'TZURL' => Property\Uri::class,

        // Relationship Component Properties
        'ATTENDEE' => Property\ICalendar\CalAddress::class,
        'CONTACT' => Property\FlatText::class,
        'ORGANIZER' => Property\ICalendar\CalAddress::class,
        'RECURRENCE-ID' => Property\ICalendar\DateTime::class,
        'RELATED-TO' => Property\FlatText::class,
        'URL' => Property\Uri::class,
        'UID' => Property\FlatText::class,

        // Recurrence Component Properties
        'EXDATE' => Property\ICalendar\DateTime::class,
        'RDATE' => Property\ICalendar\DateTime::class,
        'RRULE' => Property\ICalendar\Recur::class,
        'EXRULE' => Property\ICalendar\Recur::class, // Deprecated since rfc5545

        // Alarm Component Properties
        'ACTION' => Property\FlatText::class,
        'REPEAT' => Property\IntegerValue::class,
        'TRIGGER' => Property\ICalendar\Duration::class,

        // Change Management Component Properties
        'CREATED' => Property\ICalendar\DateTime::class,
        'DTSTAMP' => Property\ICalendar\DateTime::class,
        'LAST-MODIFIED' => Property\ICalendar\DateTime::class,
        'SEQUENCE' => Property\IntegerValue::class,

        // Request Status
        'REQUEST-STATUS' => Property\Text::class,

        // Additions from draft-daboo-valarm-extensions-04
        'ALARM-AGENT' => Property\Text::class,
        'ACKNOWLEDGED' => Property\ICalendar\DateTime::class,
        'PROXIMITY' => Property\Text::class,
        'DEFAULT-ALARM' => Property\Boolean::class,

        // Additions from draft-daboo-calendar-availability-05
        'BUSYTYPE' => Property\Text::class,
    ];

    /**
     * Returns the current document type.
     */
    public function getDocumentType(): int
    {
        return self::ICALENDAR20;
    }

    /**
     * Returns a list of all 'base components'. For instance, if an Event has
     * a recurrence rule, and one instance is overridden, the overridden event
     * will have the same UID, but will be excluded from this list.
     *
     * VTIMEZONE components will always be excluded.
     *
     * @param string|null $componentName filter by component name
     *
     * @return Component[]
     */
    public function getBaseComponents(?string $componentName = null): array
    {
        $isBaseComponent = function ($component): bool {
            if (!$component instanceof Component) {
                return false;
            }
            if ('VTIMEZONE' === $component->name) {
                return false;
            }
            if (isset($component->{'RECURRENCE-ID'})) {
                return false;
            }

            return true;
        };

        if ($componentName) {
            // Early exit
            return array_filter(
                $this->select($componentName),
                $isBaseComponent
            );
        }

        $this->ownAllChildren();
        $components = [];
        foreach ($this->children as $childGroup) {
            foreach ($childGroup as $child) {
                // A group also holds the properties of that name (a
                // "VEVENT:x" line): only they are skipped.
                if ($isBaseComponent($child)) {
                    $components[] = $child;
                }
            }
        }

        return $components;
    }

    /**
     * Returns the first component that is not a VTIMEZONE, and does not have
     * an RECURRENCE-ID.
     *
     * If there is no such component, null will be returned.
     *
     * @param string|null $componentName filter by component name
     */
    public function getBaseComponent(?string $componentName = null): ?Component
    {
        $isBaseComponent = function ($component): bool {
            if (!$component instanceof Component) {
                return false;
            }
            if ('VTIMEZONE' === $component->name) {
                return false;
            }
            if (isset($component->{'RECURRENCE-ID'})) {
                return false;
            }

            return true;
        };

        if ($componentName) {
            foreach ($this->select($componentName) as $child) {
                if ($isBaseComponent($child)) {
                    return $child;
                }
            }

            return null;
        }

        // Searching all components
        $this->ownAllChildren();
        foreach ($this->children as $childGroup) {
            foreach ($childGroup as $child) {
                if ($isBaseComponent($child)) {
                    return $child;
                }
            }
        }

        return null;
    }

    /**
     * Expand all events in this VCalendar object and return a new VCalendar
     * with the expanded events.
     *
     * If this calendar object, has events with recurrence rules, this method
     * can be used to expand the event into multiple sub-events.
     *
     * Each event will be stripped from its recurrence information, and only
     * the instances of the event in the specified time range will be left
     * alone.
     *
     * In addition, this method will cause timezone information to be stripped,
     * and normalized to UTC.
     *
     * @param \DateTimeZone|null $timeZone reference timezone for floating dates and
     *                                     times
     *
     * @throws InvalidDataException
     * @throws VObject\Recur\MaxInstancesExceededException
     */
    public function expand(\DateTimeInterface $start, \DateTimeInterface $end, ?\DateTimeZone $timeZone = null): VCalendar
    {
        $newChildren = [];
        $recurringEvents = [];
        $series = [];
        $seriesWithMaster = [];

        if (!$timeZone) {
            $timeZone = new \DateTimeZone('UTC');
        }

        // A UID is recurring when any of its VEVENTs is: its other VEVENTs,
        // such as a master without RRULE whose instance was overridden, are
        // then expanded with it.
        $recurringUids = [];
        foreach ($this->select('VEVENT') as $vevent) {
            if (!$vevent instanceof Component) {
                continue;
            }
            if (isset($vevent->{'RECURRENCE-ID'}) || isset($vevent->RRULE) || isset($vevent->RDATE)) {
                $recurringUids[self::uidOf($vevent)] = true;
            }
        }
        unset($recurringUids['']);

        foreach ($this->children() as $child) {
            if ($child instanceof Property && 'PRODID' !== $child->name) {
                // We explicitly want to ignore PRODID, because we want to
                // overwrite it with our own.
                $newChildren[] = clone $child;
            } elseif ($child instanceof Component && 'VTIMEZONE' !== $child->name) {
                // We're also stripping all VTIMEZONE objects because we're
                // converting everything to UTC.
                if ('VEVENT' === $child->name && (isset($child->{'RECURRENCE-ID'}) || isset($child->RRULE) || isset($child->RDATE) || isset($recurringUids[self::uidOf($child)]))) {
                    // Handle these a bit later.
                    $uid = self::uidOf($child);
                    if ('' === $uid) {
                        throw new InvalidDataException('Every VEVENT object must have a UID property');
                    }
                    // A second master for a UID (two objects merged, as an
                    // ICS export does) starts a new series, which gets the
                    // overrides that follow it, rather than replacing the
                    // first master.
                    if (!isset($child->{'RECURRENCE-ID'})) {
                        if (isset($seriesWithMaster[$uid])) {
                            $recurringEvents[] = [];
                            $series[$uid] = array_key_last($recurringEvents);
                        }
                        $seriesWithMaster[$uid] = true;
                    }
                    if (!isset($series[$uid])) {
                        $recurringEvents[] = [];
                        $series[$uid] = array_key_last($recurringEvents);
                    }
                    $recurringEvents[$series[$uid]][] = clone $child;
                } elseif ('VEVENT' === $child->name && $child->isInTimeRange(
                    // Floating values are read in the zone of the window: the
                    // reference zone, as for the recurring events below.
                    \DateTimeImmutable::createFromInterface($start)->setTimezone($timeZone),
                    \DateTimeImmutable::createFromInterface($end)->setTimezone($timeZone)
                )) {
                    $event = clone $child;
                    self::stripTimezones($event->children(), $timeZone);
                    $newChildren[] = self::withoutInvertedEnd($event);
                }
            }
        }

        $expandedLines = 0;
        foreach ($recurringEvents as $events) {
            try {
                $it = new EventIterator($events, null, $timeZone);
            } catch (NoInstancesException) {
                // This event is recurring, but it doesn't have a single
                // instance. We are skipping this event from the output
                // entirely.
                continue;
            }
            $it->fastForward($start);

            $instances = 0;
            $linesPerInstance = null;
            while ($it->valid() && $it->getDTStart() < $end) {
                if ($it->getDTEnd() > $start) {
                    $datesAreInUtc = false;
                    if ($it->getCurrentOverride()) {
                        $event = $it->getEventObjectInUtc();
                        self::stripTimezones($event->children(), $timeZone);
                    } else {
                        // The instances share what is not one of their own
                        // dates: it is converted once, in the master.
                        if (1 === ++$instances) {
                            self::stripMasterTimezones($events, $timeZone);
                        }
                        $event = $it->getEventObjectInUtc();
                        $datesAreInUtc = $it->instanceDatesAreInUtc();
                        foreach (self::INSTANCE_DATES as $name) {
                            $dates = $event->select($name);
                            if ($datesAreInUtc) {
                                // The iterator only writes the first one: an
                                // invalid event may have others.
                                array_shift($dates);
                            }
                            self::stripTimezones($dates, $timeZone);
                        }
                        // Not the first one, which is no larger than the
                        // event it comes from.
                        if ($instances > 1) {
                            $linesPerInstance ??= self::countLines($event->serialize());
                            $expandedLines += $linesPerInstance;
                            if (VObject\Settings::$maxExpandedLines >= 0 && $expandedLines > VObject\Settings::$maxExpandedLines) {
                                throw new VObject\Recur\MaxInstancesExceededException('The expanded events have more than '.VObject\Settings::$maxExpandedLines.' lines');
                            }
                        }
                    }
                    // A negative DURATION is replaced there as well.
                    $newChildren[] = $datesAreInUtc && !isset($event->DURATION) ? $event : self::withoutInvertedEnd($event);
                }
                $it->next();
            }
        }

        return new self($newChildren);
    }

    /**
     * The lines of a component for Settings::$maxExpandedLines: a folded line
     * is one, plus one per 1000 bytes.
     */
    private static function countLines(string $serialized): int
    {
        return substr_count($serialized, "\n") - substr_count($serialized, "\n ") + intdiv(strlen($serialized), 1000);
    }

    /**
     * The properties of an instance that are not those of its master.
     */
    private const INSTANCE_DATES = ['DTSTART', 'DTEND', 'RECURRENCE-ID'];

    /**
     * Converts the times among these properties, and in these components, to
     * UTC.
     *
     * @param array<Component|Property> $nodes
     */
    private static function stripTimezones(array $nodes, \DateTimeZone $timeZone): void
    {
        foreach ($nodes as $node) {
            if ($node instanceof Property\ICalendar\DateTime && $node->hasTime()) {
                $utcParts = self::utcParts($node);
                if (null !== $utcParts) {
                    // Reading back and writing a UTC value gives its text
                    // again.
                    $node->setParts($utcParts);
                    continue;
                }
                $dt = $node->getDateTimes($timeZone);
                // We only need to update the first timezone, because
                // setDateTimes will match all other timezones to the first.
                $dt[0] = $dt[0]->setTimeZone(new \DateTimeZone('UTC'));
                $node->setDateTimes($dt);
            } elseif ($node instanceof Component) {
                self::stripTimezones($node->children(), $timeZone);
            }
        }
    }

    /**
     * stripTimezones(), for what the instances of a recurring event take from
     * its master as it is.
     *
     * @param Component[] $events the master and its overrides
     */
    private static function stripMasterTimezones(array $events, \DateTimeZone $timeZone): void
    {
        $ignored = [...self::INSTANCE_DATES, 'RRULE', 'EXDATE', 'RDATE', 'EXRULE'];
        foreach ($events as $event) {
            if (!isset($event->{'RECURRENCE-ID'})) {
                self::stripTimezones(array_filter(
                    $event->children(),
                    static fn (Component|Property $child) => !in_array($child->name, $ignored, true)
                ), $timeZone);
            }
        }
    }

    /**
     * An end before the start is taken as the start when an event is selected
     * (see VEvent::isInTimeRange and EventIterator::getDtEnd): the expanded
     * event has that end as well.
     */
    private static function withoutInvertedEnd(VEvent $event): VEvent
    {
        // Each property is looked up once: this runs for every instance.
        $dtEnd = $event->DTEND;
        $dtStart = $event->DTSTART;
        if ($dtEnd instanceof Property\ICalendar\DateTime && $dtStart instanceof Property\ICalendar\DateTime
            && self::endsBeforeItStarts($dtStart, $dtEnd)) {
            $end = clone $dtStart;
            $end->name = 'DTEND';
            unset($event->DTEND);
            $event->add($end);
        } elseif (($duration = $event->DURATION) instanceof Property\ICalendar\Duration && 1 === $duration->getDateInterval()->invert) {
            $event->DURATION = 'PT0S';
        }

        return $event;
    }

    private static function endsBeforeItStarts(Property\ICalendar\DateTime $start, Property\ICalendar\DateTime $end): bool
    {
        $startParts = $start->hasTime() ? self::utcParts($start) : null;
        $endParts = $end->hasTime() ? self::utcParts($end) : null;
        if (null !== $startParts && null !== $endParts) {
            // YYYYMMDDTHHMMSSZ texts sort as their instants.
            return $endParts[0] < $startParts[0];
        }

        return $end->getDateTime() < $start->getDateTime();
    }

    /**
     * Returns the parts of a DATE-TIME property that has no TZID and whose
     * values (at least one) are all correct DATE-TIMEs in UTC, as strings.
     * Returns null for any other property.
     *
     * @return non-empty-list<string>|null
     */
    private static function utcParts(Property\ICalendar\DateTime $property): ?array
    {
        if (isset($property['TZID']) || [] === $property->getParts()) {
            return null;
        }
        $parts = [];
        foreach ($property->getParts() as $part) {
            $part = (string) $part;
            if (!str_ends_with($part, 'Z') || !VObject\DateTimeParser::isDateTime($part)) {
                return null;
            }
            $parts[] = $part;
        }

        return $parts;
    }

    /**
     * This method should return a list of default property values.
     */
    protected function getDefaults(): array
    {
        return [
            'VERSION' => '2.0',
            'PRODID' => '-//Sabre//Sabre VObject '.VObject\Version::VERSION.'//EN',
            'CALSCALE' => 'GREGORIAN',
        ];
    }

    /**
     * A simple list of validation rules.
     *
     * This is simply a list of properties, and how many times they either
     * must or must not appear.
     *
     * Possible values per property:
     *   * 0 - Must not appear.
     *   * 1 - Must appear exactly once.
     *   * + - Must appear at least once.
     *   * * - Can appear any number of times.
     *   * ? - May appear, but not more than once.
     */
    public function getValidationRules(): array
    {
        return [
            'PRODID' => 1,
            'VERSION' => 1,

            'CALSCALE' => '?',
            'METHOD' => '?',
        ];
    }

    /**
     * Validates the node for correctness.
     *
     * The following options are supported:
     *   Node::REPAIR - May attempt to automatically repair the problem.
     *   Node::PROFILE_CARDDAV - Validate the vCard for CardDAV purposes.
     *   Node::PROFILE_CALDAV - Validate the iCalendar for CalDAV purposes.
     *
     * This method returns an array with detected problems.
     * Every element has the following properties:
     *
     *  * level - problem level.
     *  * message - A human-readable string describing the issue.
     *  * node - A reference to the problematic node.
     *
     * The level means:
     *   1 - The issue was repaired (only happens if REPAIR was turned on).
     *   2 - A warning.
     *   3 - An error.
     */
    public function validate(int $options = 0): array
    {
        $warnings = parent::validate($options);

        if ($ver = $this->VERSION) {
            if ('2.0' !== (string) $ver) {
                $warnings[] = [
                    'level' => 3,
                    'message' => 'Only iCalendar version 2.0 as defined in rfc5545 is supported.',
                    'node' => $this,
                ];
            }
        }

        $uidList = [];
        $componentsFound = 0;
        $componentTypes = [];

        foreach ($this->children() as $child) {
            if ($child instanceof Component) {
                ++$componentsFound;

                if (!in_array($child->name, ['VEVENT', 'VTODO', 'VJOURNAL'], true)) {
                    continue;
                }
                $componentTypes[] = $child->name;

                $uid = self::uidOf($child);
                if (isset($child->UID) && '' === $uid) {
                    // RFC 5545 3.8.4.7: the UID is a globally unique
                    // identifier; recurrence expansion relies on it.
                    $warnings[] = [
                        'level' => 3,
                        'message' => 'The UID property of a '.$child->name.' component must not be empty',
                        'node' => $child,
                    ];
                }
                $isMaster = isset($child->{'RECURRENCE-ID'}) ? 0 : 1;
                if (isset($uidList[$uid])) {
                    ++$uidList[$uid]['count'];
                    if ($isMaster && $uidList[$uid]['hasMaster']) {
                        $warnings[] = [
                            'level' => 3,
                            'message' => 'More than one master object was found for the object with UID '.$uid,
                            'node' => $this,
                        ];
                    }
                    $uidList[$uid]['hasMaster'] += $isMaster;
                } else {
                    $uidList[$uid] = [
                        'count' => 1,
                        'hasMaster' => $isMaster,
                    ];
                }
            }
        }

        if (0 === $componentsFound) {
            $warnings[] = [
                'level' => 3,
                'message' => 'An iCalendar object must have at least 1 component.',
                'node' => $this,
            ];
        }

        if ($options & self::PROFILE_CALDAV) {
            if (count($uidList) > 1) {
                $warnings[] = [
                    'level' => 3,
                    'message' => 'A calendar object on a CalDAV server may only have components with the same UID.',
                    'node' => $this,
                ];
            }
            if (0 === count($componentTypes)) {
                $warnings[] = [
                    'level' => 3,
                    'message' => 'A calendar object on a CalDAV server must have at least 1 component (VTODO, VEVENT, VJOURNAL).',
                    'node' => $this,
                ];
            }
            if (count(array_unique($componentTypes)) > 1) {
                $warnings[] = [
                    'level' => 3,
                    'message' => 'A calendar object on a CalDAV server may only have 1 type of component (VEVENT, VTODO or VJOURNAL).',
                    'node' => $this,
                ];
            }

            if (isset($this->METHOD)) {
                $warnings[] = [
                    'level' => 3,
                    'message' => 'A calendar object on a CalDAV server MUST NOT have a METHOD property.',
                    'node' => $this,
                ];
            }
        }

        return $warnings;
    }

    /**
     * Returns all components with a specific UID value.
     */
    public function getByUID($uid): array
    {
        return array_filter($this->getComponents(), function ($item) use ($uid) {
            $itemUid = $item->firstProperty('UID');

            return $itemUid && $uid === $itemUid->getValue();
        });
    }

    /**
     * The UID of a component, '' without one. A component named UID, which
     * the parser accepts, is not one.
     *
     * @internal
     */
    public static function uidOf(Component $component): string
    {
        return (string) $component->firstProperty('UID');
    }
}
