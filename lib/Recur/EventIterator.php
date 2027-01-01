<?php

namespace Sabre\VObject\Recur;

use Sabre\VObject\Component;
use Sabre\VObject\Component\VEvent;
use Sabre\VObject\DateTimeParser;
use Sabre\VObject\InvalidDataException;
use Sabre\VObject\Property;
use Sabre\VObject\Settings;
use Sabre\VObject\TimeZoneUtil;

/**
 * This class is used to determine new for a recurring event, when the next
 * events occur.
 *
 * This iterator may loop infinitely in the future, therefore it is important
 * that if you use this class, you set hard limits for the amount of iterations
 * you want to handle.
 *
 * Note that currently there is not full support for the entire iCalendar
 * specification, as it's very complex and contains a lot of permutations
 * that's not yet used very often in software.
 *
 * For the focus has been on features as they actually appear in Calendaring
 * software, but this may well get expanded as needed / on demand
 *
 * The following RRULE properties are supported
 *   * UNTIL
 *   * INTERVAL
 *   * COUNT
 *   * FREQ=DAILY
 *     * BYDAY
 *     * BYHOUR
 *     * BYMONTH
 *   * FREQ=WEEKLY
 *     * BYDAY
 *     * BYHOUR
 *     * WKST
 *   * FREQ=MONTHLY
 *     * BYMONTHDAY
 *     * BYDAY
 *     * BYSETPOS
 *   * FREQ=YEARLY
 *     * BYMONTH
 *     * BYYEARDAY
 *     * BYWEEKNO
 *     * BYMONTHDAY (only if BYMONTH is also set)
 *     * BYDAY (only if BYMONTH is also set)
 *     * BYSETPOS (only if BYMONTH, BYWEEKNO or BYYEARDAY is also set)
 *
 * Anything beyond this is 'undefined', which means that it may get ignored, or
 * you may get unexpected results. The effect is that in some applications the
 * specified recurrence may look incorrect, or is missing.
 *
 * The recurrence iterator also does not yet support THISANDFUTURE.
 *
 * @copyright Copyright (C) fruux GmbH (https://fruux.com/)
 * @author Evert Pot (http://evertpot.com/)
 * @license http://sabre.io/license/ Modified BSD License
 */
class EventIterator implements \Iterator
{
    /**
     * Reference timeZone for floating dates and times.
     */
    protected \DateTimeZone $timeZone;

    /**
     * True if we're iterating an all-day event.
     */
    protected bool $allDay = false;

    /**
     * Creates the iterator.
     *
     * There's three ways to set up the iterator.
     *
     * 1. You can pass a VCALENDAR component and a UID.
     * 2. You can pass an array of VEVENTs (all UIDS should match).
     * 3. You can pass a single VEVENT component.
     *
     * Only the second method is recommended. The other 1 and 3 will be removed
     * at some point in the future.
     *
     * The $uid parameter is only required for the first method.
     *
     * @param Component|Component\VCalendar|array $input
     * @param \DateTimeZone|null                  $timeZone reference timezone for floating dates and
     *                                                      times
     *
     * @throws MaxInstancesExceededException
     * @throws NoInstancesException
     * @throws InvalidDataException
     */
    public function __construct($input, ?string $uid = null, ?\DateTimeZone $timeZone = null)
    {
        $timeZone ??= new \DateTimeZone('UTC');
        $this->timeZone = $timeZone;

        if (is_array($input)) {
            $events = $input;
        } elseif ($input instanceof VEvent) {
            // Single instance mode.
            $events = [$input];
        } else {
            // Calendar + UID mode.
            // "0" is a UID like any other.
            if (null === $uid || '' === $uid) {
                throw new \InvalidArgumentException('The UID argument is required when a VCALENDAR is passed to this constructor');
            }
            // Another component sharing the UID (a VFREEBUSY, a VTODO) is
            // not an instance of the event.
            $events = array_values(array_filter(
                $input->getByUID($uid),
                fn ($component) => $component instanceof VEvent
            ));
            if (!$events) {
                throw new \InvalidArgumentException('No events found in this calendar');
            }
        }

        /** @var VEvent[] $events */
        foreach ($events as $vevent) {
            self::assertDateTimeProperties($vevent);
            if (!isset($vevent->{'RECURRENCE-ID'})) {
                $this->masterEvent = $vevent;
            } else {
                $this->exceptions[
                    $vevent->{'RECURRENCE-ID'}->getDateTime($this->timeZone)->getTimeStamp()
                ] = true;
                $this->overriddenEvents[] = $vevent;
            }
        }

        $masterless = false;
        if (!$this->masterEvent) {
            // No base event was found. CalDAV does allow cases where only
            // overridden instances are stored.
            //
            // In this particular case, the overridden instances are the only
            // instances. The first one is used as the master for the values
            // that apply to the whole event, but it generates no instance of
            // its own: it is yielded as an overridden instance, like the
            // others.
            if (!count($this->overriddenEvents)) {
                throw new \InvalidArgumentException('This VCALENDAR did not have an event with UID: '.$uid);
            }
            $this->masterEvent = $this->overriddenEvents[0];
            $masterless = true;
        }

        if (isset($this->masterEvent->DURATION) && !$this->masterEvent->DURATION instanceof Property\ICalendar\Duration) {
            throw new InvalidDataException('DURATION must be a duration value');
        }

        // A component may have the name of a property.
        if (!$masterless && isset($this->masterEvent->RRULE) && !$this->masterEvent->RRULE instanceof Property) {
            throw new InvalidDataException('RRULE must be a recurrence rule');
        }

        $this->startDate = $this->masterEvent->DTSTART->getDateTime($this->timeZone);
        $this->allDay = !$this->masterEvent->DTSTART->hasTime();
        // A VALUE=DATE property may still hold a date-time (an object stored
        // without validate() repairing it): the instance is the whole day, as
        // getEventObject() writes it.
        if ($this->allDay) {
            $this->startDate = $this->startDate->setTime(0, 0);
        }

        if (isset($this->masterEvent->EXDATE)) {
            foreach ($this->masterEvent->EXDATE as $exDate) {
                foreach ($exDate->getDateTimes($this->timeZone) as $dt) {
                    if (!$exDate->hasTime()) {
                        $dt = $dt->setTime(0, 0);
                    }
                    $this->exceptions[$dt->getTimeStamp()] = true;
                }
            }
        }

        if ($this->allDay) {
            // The instances of an all-day event are days: so are the
            // instances a RECURRENCE-ID or EXDATE with a time takes out.
            $days = [];
            foreach (array_keys($this->exceptions) as $timestamp) {
                $days[(new \DateTimeImmutable('@'.$timestamp))->setTimezone($this->timeZone)->setTime(0, 0)->getTimestamp()] = true;
            }
            $this->exceptions = $days;
        }

        // The duration of an all-day event is a number of whole days. It is
        // measured in UTC, so that a change of UTC offset in the reference
        // timezone does not shorten or lengthen it.
        $durationTimeZone = $this->allDay ? new \DateTimeZone('UTC') : $this->timeZone;
        $durationStart = $this->masterEvent->DTSTART->getDateTime($durationTimeZone);
        if ($this->allDay) {
            $durationStart = $durationStart->setTime(0, 0);
        }
        if (isset($this->masterEvent->DTEND)) {
            $durationEnd = $this->masterEvent->DTEND->getDateTime($durationTimeZone);
            if (!$this->masterEvent->DTEND->hasTime()) {
                $durationEnd = $durationEnd->setTime(0, 0);
            }
            $this->eventDuration = $durationEnd->getTimeStamp() - $durationStart->getTimeStamp();
        } elseif (isset($this->masterEvent->DURATION)) {
            $duration = $this->masterEvent->DURATION->getDateInterval();
            $end = $durationStart->add($duration);
            $this->eventDuration = $end->getTimeStamp() - $durationStart->getTimeStamp();
        } elseif ($this->allDay) {
            $this->eventDuration = 3600 * 24;
        } else {
            $this->eventDuration = 0;
        }
        // A DTEND before DTSTART is invalid (RFC 5545 section 3.8.2.2): such
        // an event is taken as lasting zero seconds, so that it is found at
        // its start rather than in ranges reaching back to its DTEND.
        $this->eventDuration = max(0, $this->eventDuration);

        if ($masterless) {
            // The single instance of the default rule below is the start of
            // the first overridden instance, which is yielded as such.
            $this->exceptions[$this->startDate->getTimestamp()] = true;
        }

        if (!$masterless && isset($this->masterEvent->RDATE)) {
            $rdateLists = [];
            foreach ($this->masterEvent->RDATE as $rdate) {
                if (!$rdate instanceof Property) {
                    throw new InvalidDataException('RDATE values must be dates, date-times or periods');
                }
                $rdateLists[] = $this->rdateStarts($rdate);
            }
            $rdateValues = array_merge([], ...$rdateLists);
            if ($this->allDay) {
                // An instance of an all-day event is all-day as well, as
                // getEventObject() writes it, whatever the RDATE holds.
                $rdateValues = array_map(
                    fn (\DateTimeInterface $start) => new \DateTimeImmutable($start->format('Y-m-d'), $this->startDate->getTimezone()),
                    $rdateValues
                );
            }
            $this->indexPeriodDurations();
            $this->recurIterator = new RDateIterator(
                $rdateValues,
                $this->startDate
            );
            if (isset($this->masterEvent->RRULE)) {
                // The recurrence set is the union of the RRULE and RDATE
                // instances.
                $this->recurIterator = new RecurrenceSetIterator(
                    new RRuleIterator($this->masterEvent->RRULE->getParts(), $this->startDate),
                    $this->recurIterator
                );
            }
        } elseif (!$masterless && isset($this->masterEvent->RRULE)) {
            $this->recurIterator = new RRuleIterator(
                $this->masterEvent->RRULE->getParts(),
                $this->startDate
            );
        } else {
            $this->recurIterator = new RRuleIterator(
                [
                    'FREQ' => 'DAILY',
                    'COUNT' => 1,
                ],
                $this->startDate
            );
        }

        $this->rewind();
        if (!$this->valid()) {
            throw new NoInstancesException('This recurrence rule does not generate any valid instances');
        }
    }

    /**
     * Ensures the date properties the iterator reads are date or date-time
     * values, so that malformed events (e.g. RECURRENCE-ID;VALUE=PERIOD)
     * are rejected with an InvalidDataException.
     *
     * @throws InvalidDataException
     */
    private static function assertDateTimeProperties(VEvent $vevent): void
    {
        if (!isset($vevent->DTSTART)) {
            throw new InvalidDataException('A VEVENT must have a DTSTART to be expanded');
        }
        foreach (['DTSTART', 'DTEND', 'RECURRENCE-ID', 'EXDATE'] as $name) {
            foreach ($vevent->select($name) as $property) {
                if (!$property instanceof Property\ICalendar\DateTime) {
                    throw new InvalidDataException($name.' must be a date or date-time value');
                }
            }
        }
    }

    /**
     * Returns the instance starts listed by an RDATE property.
     *
     * Each RDATE property is resolved in its own time zone: its TZID, a UTC
     * value, or the time zone of DTSTART for a floating or DATE value. For a
     * PERIOD value, the instance starts at the start of the period.
     *
     * @return \DateTimeInterface[]
     *
     * @throws InvalidDataException
     */
    private function rdateStarts(Property $rdate): array
    {
        $timeZone = $this->startDate->getTimezone();

        if ($rdate instanceof Property\ICalendar\DateTime) {
            return $rdate->getDateTimes($timeZone);
        }

        if ($rdate instanceof Property\ICalendar\Period) {
            if (isset($rdate['TZID'])) {
                $timeZone = TimeZoneUtil::getTimeZone((string) $rdate['TZID'], $rdate->root);
            }
            $starts = [];
            foreach ($rdate->getParts() as $period) {
                $parts = explode('/', (string) $period, 2);
                $start = DateTimeParser::parse($parts[0], $timeZone);
                if (!$start instanceof \DateTimeInterface) {
                    throw new InvalidDataException('RDATE periods must start with a date-time, got: '.$period);
                }
                $starts[] = $start;
                $end = self::periodEnd($start, $parts[1] ?? '', $timeZone);
                if (null !== $end) {
                    $this->periods[] = [$start, $end];
                }
            }

            return $starts;
        }

        throw new InvalidDataException('RDATE values must be dates, date-times or periods');
    }

    /**
     * The end of a period starting at $start: its explicit end, or $start
     * plus its duration (RFC 5545 section 3.3.9). Null when it has neither,
     * the instance then lasting as long as the master, as before PERIOD
     * values were read.
     */
    private static function periodEnd(\DateTimeInterface $start, string $end, \DateTimeZone $timeZone): ?\DateTimeInterface
    {
        if ('' === $end) {
            return null;
        }
        try {
            $end = DateTimeParser::parse($end, $timeZone);
        } catch (InvalidDataException) {
            return null;
        }

        if ($end instanceof \DateInterval) {
            $end = \DateTimeImmutable::createFromInterface($start)->add($end);
        }

        // A duration can take the end past the year 9999, which PHP cannot
        // read back from text (indexPeriodDurations() does): it ends there,
        // as the dates getEventObject() writes.
        return self::notAfterYear9999(\DateTimeImmutable::createFromInterface($end));
    }

    /**
     * Indexes the duration of each RDATE period by the timestamp of its
     * start, as next() yields it, see getDtEnd().
     *
     * The duration of an all-day instance is a number of whole days, those
     * the period covers, at least one.
     */
    private function indexPeriodDurations(): void
    {
        foreach ($this->periods as [$start, $end]) {
            if ($this->allDay) {
                $first = new \DateTimeImmutable($start->format('Y-m-d'), new \DateTimeZone('UTC'));
                $last = new \DateTimeImmutable($end->format('Y-m-d'), new \DateTimeZone('UTC'));
                if ($end->format('His') > '000000' && $end->format('Y-m-d') < '9999-12-31') {
                    // The period ends during that day: the day is covered,
                    // up to 9999-12-31 which getEventObject() writes.
                    $last = $last->modify('+1 day');
                }
                $duration = max(86400, $last->getTimestamp() - $first->getTimestamp());
                $stamp = (new \DateTimeImmutable($start->format('Y-m-d'), $this->startDate->getTimezone()))->getTimestamp();
            } else {
                // An end before the start is taken as the start, as for
                // the master.
                $duration = max(0, $end->getTimestamp() - $start->getTimestamp());
                $stamp = $start->getTimestamp();
            }
            // Two periods with the same start are one instance: it lasts
            // as long as the longer one.
            $this->periodDurations[$stamp] = max($duration, $this->periodDurations[$stamp] ?? 0);
        }
        $this->periods = [];
    }

    /**
     * Returns the duration of the current instance from the master, in
     * seconds: the duration of its RDATE period when it starts one, else the
     * master's.
     *
     * The instance of DTSTART is the master itself, its end is its DTEND or
     * DURATION.
     */
    private function currentDuration(): int
    {
        return $this->currentIsPeriod() ? $this->periodDurations[$this->currentDate->getTimestamp()] : $this->eventDuration;
    }

    /**
     * Tells if the current instance from the master gets its end from an
     * RDATE period, see currentDuration().
     */
    private function currentIsPeriod(): bool
    {
        return $this->periodDurations
            && isset($this->periodDurations[$this->currentDate->getTimestamp()])
            && $this->currentDate->getTimestamp() !== $this->startDate->getTimestamp();
    }

    /**
     * Returns the date for the current position of the iterator.
     */
    #[\ReturnTypeWillChange]
    public function current(): ?\DateTimeImmutable
    {
        if ($this->currentDate) {
            return clone $this->currentDate;
        }

        return null;
    }

    /**
     * This method returns the start date for the current iteration of the
     * event.
     */
    public function getDtStart(): ?\DateTimeImmutable
    {
        if ($this->currentDate) {
            return clone $this->currentDate;
        }

        return null;
    }

    /**
     * This method returns the end date for the current iteration of the
     * event.
     *
     * @throws MaxInstancesExceededException|InvalidDataException
     */
    public function getDtEnd(): ?\DateTimeImmutable
    {
        if (!$this->valid()) {
            return null;
        }
        if ($this->currentOverriddenEvent) {
            // An overridden instance is a VEVENT of its own: its end comes
            // from its DTEND or DURATION, else it lasts zero seconds, or one
            // day for a DATE start (RFC 5545 section 3.6.1).
            $override = $this->currentOverriddenEvent;
            // An end before the start (invalid, RFC 5545 section 3.8.2.2)
            // is taken as the start.
            if (isset($override->DTEND)) {
                return max($override->DTEND->getDateTime($this->timeZone), $this->currentDate);
            }
            if (isset($override->DURATION)) {
                if (!$override->DURATION instanceof Property\ICalendar\Duration) {
                    throw new InvalidDataException('DURATION must be a duration value');
                }

                return max($this->currentDate->add($override->DURATION->getDateInterval()), $this->currentDate);
            }

            return $override->DTSTART->hasTime() ? clone $this->currentDate : $this->currentDate->modify('+1 day');
        }
        if ($this->allDay) {
            // All-day events last a number of whole days: add them to the
            // wall-clock date, whatever the UTC offset changes in between.
            return self::notAfterYear9999($this->currentDate->modify('+'.$this->currentDuration().' seconds'));
        }

        // The duration is elapsed time: modify('+N seconds') would add it to
        // the wall-clock time, which is off by the offset change when the
        // instance spans a DST transition.
        return self::notAfterYear9999($this->currentDate->setTimestamp($this->currentDate->getTimestamp() + $this->currentDuration()));
    }

    /**
     * Returns the override of the current instance, or null when the instance
     * comes from the master. Unlike getEventObject(), this builds no VEVENT.
     */
    public function getCurrentOverride(): ?VEvent
    {
        return $this->currentOverriddenEvent;
    }

    /**
     * Returns a VEVENT for the current iterations of the event.
     *
     * This VEVENT will have a recurrence id, and its DTSTART and DTEND
     * altered.
     *
     * @throws MaxInstancesExceededException
     * @throws InvalidDataException
     */
    public function getEventObject(): VEvent
    {
        return $this->buildEventObject(false);
    }

    /**
     * getEventObject() for VCalendar::expand(): the DTSTART, DTEND and
     * RECURRENCE-ID of an instance from the master are written in UTC
     * whenever that is the text expand() would make of them by reading back
     * their local time, so that it has nothing to parse again.
     *
     * @internal
     *
     * @throws MaxInstancesExceededException
     * @throws InvalidDataException
     */
    public function getEventObjectInUtc(): VEvent
    {
        return $this->buildEventObject(true);
    }

    /**
     * Tells if the DTSTART, DTEND and RECURRENCE-ID that the last call to
     * getEventObjectInUtc() wrote are correct UTC times, with an end that is
     * not before the start: VCalendar::expand() has nothing to convert or to
     * check in them.
     *
     * @internal
     */
    public function instanceDatesAreInUtc(): bool
    {
        return $this->instanceDatesAreInUtc;
    }

    /**
     * @throws MaxInstancesExceededException
     * @throws InvalidDataException
     */
    private function buildEventObject(bool $inUtc): VEvent
    {
        $this->instanceDatesAreInUtc = false;
        if ($this->currentOverriddenEvent) {
            // An instance does not recur: recurrence properties of an
            // overridden instance are dropped, as from the master's copies.
            if (!isset($this->currentOverriddenEvent->RRULE)
                && !isset($this->currentOverriddenEvent->RDATE)
                && !isset($this->currentOverriddenEvent->EXDATE)
                && !isset($this->currentOverriddenEvent->EXRULE)) {
                return $this->currentOverriddenEvent;
            }
            $event = clone $this->currentOverriddenEvent;
            unset($event->RRULE, $event->RDATE, $event->EXDATE, $event->EXRULE);

            return $event;
        }

        if (null === $this->instanceSource) {
            $this->instanceSource = clone $this->masterEvent;
            unset(
                $this->instanceSource->RRULE,
                $this->instanceSource->EXDATE,
                $this->instanceSource->RDATE,
                $this->instanceSource->EXRULE,
                $this->instanceSource->{'RECURRENCE-ID'}
            );
            // The instances only differ by their dates: they share the rest,
            // which may be large.
            $this->instanceSource->shareChildren();
        }
        $event = clone $this->instanceSource;

        // Each property is looked up once: a magic read selects among all
        // the children, and this runs for every instance. setInstanceDate()
        // and the unset of VALUE change these objects, they do not replace
        // them.
        $dtStartProp = $event->DTSTART;
        $dtEndProp = $event->DTEND;

        if (null === $dtEndProp && $this->currentIsPeriod()) {
            // The instance of an RDATE period ends with the period, not
            // after the master's DURATION: it gets a DTEND of its own, of
            // the type of its DTSTART, written below.
            unset($event->DURATION);
            $dtEndProp = clone $dtStartProp;
            $dtEndProp->name = 'DTEND';
            $event->add($dtEndProp);
        }

        // A timed start with a DATE end: the end below is floating when the
        // start, as written, is. That depends on the text of the start, so
        // both are written as they always were.
        $startHasTime = $dtStartProp->hasTime();
        $endHasTime = null !== $dtEndProp && $dtEndProp->hasTime();
        if (null !== $dtEndProp && $startHasTime && !$endHasTime) {
            $inUtc = false;
        }

        // A floating time is written as the wall-clock time in the reference
        // time zone: an RDATE instance keeps the time zone of its RDATE, a
        // TZID or UTC, which must not be written as floating time.
        $dtStart = $this->getDtStart();
        $startIsFloating = $dtStartProp->isFloating();
        if ($startHasTime && $startIsFloating) {
            $dtStart = $dtStart->setTimezone($this->timeZone);
        }
        $datesAreInUtc = $this->setInstanceDate($dtStartProp, $dtStart, $startIsFloating, $inUtc && $startHasTime);
        if (null !== $dtEndProp) {
            $dtEnd = $this->getDtEnd();
            $floating = $dtEndProp->isFloating();
            // The end of an instance with a time has a time, even if the
            // master has a DATE in DTEND: a date would truncate it.
            if ($startHasTime && !$endHasTime) {
                unset($dtEndProp['VALUE']);
                $endHasTime = true;
                // As the start is now written, which may be in UTC.
                $floating = $dtStartProp->isFloating();
            }
            if ($endHasTime && $floating) {
                $dtEnd = $dtEnd->setTimezone($this->timeZone);
            }
            $dtEnd = self::notAfterYear9999($dtEnd);
            $datesAreInUtc = $this->setInstanceDate($dtEndProp, $dtEnd, $floating, $inUtc && $endHasTime)
                && $datesAreInUtc
                && $dtEnd->getTimestamp() >= $dtStart->getTimestamp();
        }
        $this->instanceDatesAreInUtc = $datesAreInUtc;
        $recurid = clone $dtStartProp;
        $recurid->name = 'RECURRENCE-ID';
        $event->add($recurid);

        return $event;
    }

    /**
     * Sets a date of an instance from the master, in UTC with $inUtc (for a
     * property with a time) when VCalendar::expand() would read it back as
     * the same instant.
     *
     * @return bool whether it is written in UTC, in a year far enough from 0
     *              and 9999 for its text to be a correct one
     */
    private function setInstanceDate(Property\ICalendar\DateTime $property, \DateTimeImmutable $date, bool $floating, bool $inUtc): bool
    {
        if ($inUtc && $this->readsBackAsTheSameInstant($property, $date, $floating)) {
            $property->setDateTime($date->setTimezone(self::utc()));
            $timestamp = $date->getTimestamp();

            return $timestamp >= self::FIRST_CHECKED_TIMESTAMP && $timestamp <= self::LAST_TIMESTAMP - self::OFFSET_MARGIN;
        }
        $property->setDateTime($date, $floating);

        return false;
    }

    /**
     * Zone names whose TZID resolves back to the same zone, see
     * readsBackAsTheSameInstant().
     *
     * @var array<string, bool>
     */
    private array $zoneResolvesToItself = [];

    /**
     * Tells if writing $date as setDateTime($date, $floating) does, then
     * reading it back as VCalendar::expand() does, gives $date's instant.
     *
     * The local text is read back in the reference zone when floating, else
     * in the zone its TZID resolves to. setDateTimes() writes a local time
     * that would read back as another instant (the second occurrence of a
     * repeated hour) in UTC. So the instant is kept when the zone read back
     * is the zone written and both texts have a 4-digit year.
     */
    private function readsBackAsTheSameInstant(Property\ICalendar\DateTime $property, \DateTimeImmutable $date, bool $floating): bool
    {
        if ($floating) {
            // getEventObject() moved a floating $date to the reference zone,
            // the zone expand() reads it back in.
            $zone = $this->timeZone;
        } else {
            $zone = $date->getTimezone();
        }
        $timestamp = $date->getTimestamp();
        if ($timestamp < self::FIRST_TIMESTAMP + self::OFFSET_MARGIN || $timestamp > self::LAST_TIMESTAMP - self::OFFSET_MARGIN) {
            foreach ([$date->setTimezone($zone), $date->setTimezone(self::utc())] as $text) {
                $year = (int) $text->format('Y');
                if ($year < 0 || $year > 9999) {
                    return false;
                }
            }
        }
        if ($floating) {
            return $date->getTimezone()->getName() === $zone->getName();
        }

        $name = $zone->getName();
        if (in_array($name, Property\ICalendar\DateTime::UTC_ZONE_NAMES, true)) {
            return true;
        }
        // The TZID resolves through the finders, the VTIMEZONEs of the
        // calendar, then the default zone: it can name another zone.
        if (!isset($this->zoneResolvesToItself[$name])) {
            $resolved = TimeZoneUtil::getTimeZone($name, $property->root);
            $this->zoneResolvesToItself[$name] = $resolved->__serialize() === $zone->__serialize();
        }

        return $this->zoneResolvesToItself[$name];
    }

    /**
     * 0000-01-01T00:00:00Z and 9999-12-31T23:59:59Z, the first and last
     * instants iCalendar can write (the year has 4 digits).
     */
    private const FIRST_TIMESTAMP = -62167219200;
    private const LAST_TIMESTAMP = 253402300799;

    /**
     * 0002-01-01T00:00:00Z: DateTimeParser refuses the year 0.
     */
    private const FIRST_CHECKED_TIMESTAMP = -62104060800;

    /**
     * More than any UTC offset PHP accepts (99:59): an instant further than
     * that from FIRST_TIMESTAMP and LAST_TIMESTAMP has a 4-digit year in
     * any time zone, so its dates need not be built to check it.
     */
    private const OFFSET_MARGIN = 5 * 86400;

    private static ?\DateTimeZone $utc = null;

    /**
     * One UTC zone for all the instances: DateTimeZone is immutable.
     */
    private static function utc(): \DateTimeZone
    {
        return self::$utc ??= new \DateTimeZone('UTC');
    }

    /**
     * The duration added to a later instance can take its end past
     * 9999-12-31, which iCalendar cannot write (the year has 4 digits, RFC
     * 5545 section 3.3.4): such an end is the last second of 9999, both in
     * UTC and in its own time zone.
     */
    private static function notAfterYear9999(\DateTimeImmutable $dateTime): \DateTimeImmutable
    {
        if ($dateTime->getTimestamp() <= self::LAST_TIMESTAMP - self::OFFSET_MARGIN) {
            // Neither its UTC nor its local year can pass 9999.
            return $dateTime;
        }
        $last = new \DateTimeImmutable('9999-12-31 23:59:59', self::utc());
        if ($dateTime > $last) {
            $dateTime = $last->setTimezone($dateTime->getTimezone());
        }
        if ((int) $dateTime->format('Y') > 9999) {
            $dateTime = $dateTime->setDate(9999, 12, 31)->setTime(23, 59, 59);
        }

        return $dateTime;
    }

    /**
     * Returns the current position of the iterator.
     *
     * This is for us simply a 0-based index.
     */
    #[\ReturnTypeWillChange]
    public function key(): int
    {
        // The counter is always 1 ahead.
        return $this->counter - 1;
    }

    /**
     * This is called after next, to see if the iterator is still at a valid
     * position, or if it's at the end.
     *
     * @throws MaxInstancesExceededException
     */
    #[\ReturnTypeWillChange]
    public function valid(): bool
    {
        if ($this->counter + $this->skippedInstants > Settings::$maxRecurrences && -1 !== Settings::$maxRecurrences) {
            throw new MaxInstancesExceededException('Recurring events are only allowed to generate '.Settings::$maxRecurrences);
        }

        return (bool) $this->currentDate;
    }

    /**
     * Sets the iterator back to the starting point.
     *
     * @throws InvalidDataException
     */
    #[\ReturnTypeWillChange]
    public function rewind(): void
    {
        $this->recurIterator->rewind();
        // re-creating overridden event index.
        $index = [];
        foreach ($this->overriddenEvents as $key => $event) {
            /** @var VEvent $event */
            $stamp = $event->DTSTART->getDateTime($this->timeZone)->getTimeStamp();
            $index[$stamp][] = $key;
        }
        krsort($index);
        $this->counter = 0;
        $this->skippedInstants = 0;
        $this->lastRecurTimestamp = null;
        $this->overriddenEventsIndex = $index;
        $this->currentOverriddenEvent = null;

        $this->nextDate = null;
        $this->currentDate = clone $this->startDate;

        $this->next();
    }

    /**
     * Advances the iterator with one step.
     *
     * @throws InvalidDataException|MaxInstancesExceededException
     */
    #[\ReturnTypeWillChange]
    public function next(): void
    {
        $this->currentOverriddenEvent = null;
        ++$this->counter;
        if ($this->nextDate) {
            // We had a stored value.
            $nextDate = $this->nextDate;
            $this->nextDate = null;
        } else {
            // We need to ask rruleparser for the next date.
            // We need to do this until we find a date that's not in the
            // exception list.
            while (true) {
                if (!$this->recurIterator->valid()) {
                    $nextDate = null;
                    break;
                }
                $nextDate = $this->recurIterator->current();
                $this->recurIterator->next();
                if ($this->allDay) {
                    // An instance of an all-day event is a day (RFC 5545
                    // section 3.8.5.3), as getEventObject() writes it: a
                    // sub-daily rule (FREQ=HOURLY) yields each of its days
                    // once. The instants skipped count toward the limit
                    // on instances, so that the work stays bounded by it.
                    $nextDate = (clone $nextDate)->setTime(0, 0);
                    if (null !== $this->lastRecurTimestamp && $nextDate->getTimestamp() <= $this->lastRecurTimestamp) {
                        ++$this->skippedInstants;
                        if ($this->counter + $this->skippedInstants > Settings::$maxRecurrences && -1 !== Settings::$maxRecurrences) {
                            throw new MaxInstancesExceededException('Recurring events are only allowed to generate '.Settings::$maxRecurrences);
                        }
                        continue;
                    }
                    $this->lastRecurTimestamp = $nextDate->getTimestamp();
                }
                if (!isset($this->exceptions[$nextDate->getTimeStamp()])) {
                    break;
                }
            }
        }

        // $nextDate now contains what rrule thinks is the next one, but an
        // overridden event may cut ahead.
        if ($this->overriddenEventsIndex) {
            $offsets = end($this->overriddenEventsIndex);
            $timestamp = key($this->overriddenEventsIndex);
            $offset = end($offsets);
            if (!$nextDate || $timestamp < $nextDate->getTimeStamp()) {
                // Overridden event comes first.
                $this->currentOverriddenEvent = $this->overriddenEvents[$offset];

                // Putting the rrule next date aside.
                $this->nextDate = $nextDate;
                $this->currentDate = $this->currentOverriddenEvent->DTSTART->getDateTime($this->timeZone);

                // Ensuring that this item will only be used once.
                array_pop($this->overriddenEventsIndex[$timestamp]);
                if (!$this->overriddenEventsIndex[$timestamp]) {
                    array_pop($this->overriddenEventsIndex);
                }

                // Exit point!
                return;
            }
        }

        $this->currentDate = $nextDate;
    }

    /**
     * Quickly jump to a date in the future.
     *
     * @throws MaxInstancesExceededException|InvalidDataException
     */
    public function fastForward(\DateTimeInterface $dateTime): void
    {
        while ($this->valid() && $this->getDtEnd() <= $dateTime) {
            $this->next();
        }
    }

    /**
     * Returns true if this recurring event never ends.
     */
    public function isInfinite(): bool
    {
        return $this->recurIterator->isInfinite();
    }

    /**
     * RRULE parser.
     *
     * @var RRuleIterator|RDateIterator|RecurrenceSetIterator
     */
    protected \Iterator $recurIterator;

    /**
     * The duration, in seconds, of the master event.
     *
     * We use this to calculate the DTEND for subsequent events.
     */
    protected $eventDuration;

    /**
     * The RDATE periods, as [start, end], until indexPeriodDurations().
     *
     * @var list<array{\DateTimeInterface, \DateTimeInterface}>
     */
    private array $periods = [];

    /**
     * The duration in seconds of the instances that start an RDATE period,
     * by the timestamp of their start.
     *
     * @var array<int, int>
     */
    private array $periodDurations = [];

    /**
     * A reference to the main (master) event.
     */
    protected ?VEvent $masterEvent = null;

    /**
     * The master event without its recurrence properties, as of its first
     * instance: the instances are copies of it, see buildEventObject().
     */
    private ?VEvent $instanceSource = null;

    /**
     * See instanceDatesAreInUtc().
     */
    private bool $instanceDatesAreInUtc = false;

    /**
     * List of overridden events.
     */
    protected array $overriddenEvents = [];

    /**
     * Overridden event index.
     *
     * Key is timestamp, value is the list of indexes of the item in the $overriddenEvent
     * property.
     */
    protected array $overriddenEventsIndex;

    /**
     * A list of recurrence-id's that are either part of EXDATE, or are
     * overridden.
     */
    protected array $exceptions = [];

    /**
     * Internal event counter.
     */
    protected int $counter = 0;

    /**
     * The instants of the recurrence an all-day event skips because they
     * fall on the day of the previous one: they count toward
     * Settings::$maxRecurrences.
     */
    private int $skippedInstants = 0;

    /**
     * The day of the last instant of the recurrence an all-day event took.
     */
    private ?int $lastRecurTimestamp = null;

    /**
     * The very start of the iteration process.
     */
    protected ?\DateTimeImmutable $startDate;

    /**
     * Where we are currently in the iteration process.
     */
    protected ?\DateTimeImmutable $currentDate = null;

    /**
     * The next date from the rrule parser.
     *
     * Sometimes we need to temporary store the next date, because an
     * overridden event came before.
     */
    protected ?\DateTimeImmutable $nextDate = null;

    /**
     * The event that overwrites the current iteration.
     */
    protected ?VEvent $currentOverriddenEvent = null;
}
