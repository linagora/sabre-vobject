<?php

namespace Sabre\VObject;

use Sabre\VObject\Component\Available;
use Sabre\VObject\Component\VAvailability;
use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\Component\VEvent;
use Sabre\VObject\Component\VFreeBusy;
use Sabre\VObject\Property\ICalendar\DateTime;
use Sabre\VObject\Recur\EventIterator;
use Sabre\VObject\Recur\NoInstancesException;

/**
 * This class helps with generating FREEBUSY reports based on existing sets of
 * objects.
 *
 * It only looks at VEVENT and VFREEBUSY objects from the sourcedata, and
 * generates a single VFREEBUSY object.
 *
 * VFREEBUSY components are described in RFC5545, The rules for what should
 * go in a single freebusy report is taken from RFC4791, section 7.10.
 *
 * @copyright Copyright (C) fruux GmbH (https://fruux.com/)
 * @author Evert Pot (http://evertpot.com/)
 * @license http://sabre.io/license/ Modified BSD License
 */
class FreeBusyGenerator
{
    /**
     * Input objects.
     */
    protected array $objects = [];

    /**
     * Start of range.
     */
    protected ?\DateTimeInterface $start;

    /**
     * End of range.
     */
    protected ?\DateTimeInterface $end;

    /**
     * VCALENDAR object.
     */
    protected ?Document $baseObject = null;

    /**
     * Reference timezone.
     *
     * When we are calculating busy times, and we come across so-called
     * floating times (times without a timezone), we use the reference timezone
     * instead.
     *
     * This is also used for all-day events.
     *
     * This defaults to UTC.
     */
    protected \DateTimeZone $timeZone;

    /**
     * A VAVAILABILITY document.
     *
     * If this is set, its information will be included when calculating
     * freebusy time.
     */
    protected ?Document $vavailability = null;

    /**
     * Creates the generator.
     *
     * Check the setTimeRange and setObjects methods for details about the
     * arguments.
     */
    public function __construct(?\DateTimeInterface $start = null, ?\DateTimeInterface $end = null, $objects = null, ?\DateTimeZone $timeZone = null)
    {
        $this->setTimeRange($start, $end);

        if ($objects) {
            $this->setObjects($objects);
        }
        $timeZone ??= new \DateTimeZone('UTC');
        $this->setTimeZone($timeZone);
    }

    /**
     * Sets the VCALENDAR object.
     *
     * If this is set, it will not be generated for you. You are responsible
     * for setting things like the METHOD, CALSCALE, VERSION, etc..
     *
     * The VFREEBUSY object will be automatically added though.
     */
    public function setBaseObject(Document $vcalendar): void
    {
        $this->baseObject = $vcalendar;
    }

    /**
     * Sets a VAVAILABILITY document.
     */
    public function setVAvailability(Document $vcalendar): void
    {
        $this->vavailability = $vcalendar;
    }

    /**
     * Sets the input objects.
     *
     * You must either specify a vcalendar object as a string, or as the parse
     * Component.
     * It's also possible to specify multiple objects as an array.
     */
    public function setObjects($objects): void
    {
        if (!is_array($objects)) {
            $objects = [$objects];
        }

        $this->objects = [];
        foreach ($objects as $object) {
            if (is_string($object) || is_resource($object)) {
                $this->objects[] = Reader::read($object);
            } elseif ($object instanceof Component) {
                $this->objects[] = $object;
            } else {
                throw new \InvalidArgumentException('You can only pass strings or \\Sabre\\VObject\\Component arguments to setObjects');
            }
        }
    }

    /**
     * Sets the time range.
     *
     * Any freebusy object falling outside this time range will be ignored.
     *
     * @throws \Exception
     */
    public function setTimeRange(?\DateTimeInterface $start = null, ?\DateTimeInterface $end = null): void
    {
        if (!$start) {
            $start = new \DateTimeImmutable(Settings::$minDate);
        }
        if (!$end) {
            $end = new \DateTimeImmutable(Settings::$maxDate);
        }
        $this->start = $start;
        $this->end = $end;
    }

    /**
     * Sets the reference timezone for floating times.
     */
    public function setTimeZone(\DateTimeZone $timeZone): void
    {
        $this->timeZone = $timeZone;
    }

    /**
     * Parses the input data and returns a correct VFREEBUSY object, wrapped in
     * a VCALENDAR.
     *
     * @throws InvalidDataException|Recur\MaxInstancesExceededException
     */
    public function getResult(): Component
    {
        $fbData = new FreeBusyData(
            $this->start->getTimeStamp(),
            $this->end->getTimeStamp()
        );
        if (null !== $this->vavailability) {
            $this->calculateAvailability($fbData, $this->vavailability);
        }

        $this->calculateBusy($fbData, $this->objects);

        return $this->generateFreeBusyCalendar($fbData);
    }

    /**
     * This method takes a VAVAILABILITY component and figures out all the
     * available times.
     *
     * @throws InvalidDataException|Recur\MaxInstancesExceededException
     */
    protected function calculateAvailability(FreeBusyData $fbData, VCalendar $vavailability): void
    {
        // Only the components count (RFC 7953 section 3): a property that
        // happens to be named VAVAILABILITY or AVAILABLE has no time range.
        // A VAVAILABILITY we cannot place is skipped, as an AVAILABLE is.
        $vavailComps = [];
        foreach ($vavailability->select('VAVAILABILITY') as $child) {
            if (!$child instanceof VAvailability) {
                continue;
            }
            try {
                [$start, $end] = $child->getEffectiveStartEnd();
            } catch (InvalidDataException) {
                continue;
            }
            // We need to order the components by priority. Priority 1 comes
            // first, up until priority 9. Priority 0 comes after priority 9.
            // No priority implies priority 0.
            //
            // Yes, I'm serious.
            $priority = $child->PRIORITY instanceof Property ? (int) $child->PRIORITY->getValue() : 0;
            $vavailComps[] = [$child, $start, $end, 0 === $priority ? 10 : $priority];
        }
        usort($vavailComps, fn ($a, $b) => $a[3] <=> $b[3]);

        // Now we go over all the VAVAILABILITY components and figure if
        // there's any we don't need to consider.
        //
        // This is because of one of two reasons: either the
        // VAVAILABILITY component falls outside the time we are interested in,
        // or a different VAVAILABILITY component with a higher priority has
        // already completely covered the time-range.
        $new = [];

        foreach ($vavailComps as $entry) {
            [, $compStart, $compEnd] = $entry;

            // We don't care about date-times that are earlier or later than the
            // start and end of the freebusy report, so this gets normalized
            // first.
            if (is_null($compStart) || $compStart < $this->start) {
                $compStart = $this->start;
            }
            if (is_null($compEnd) || $compEnd > $this->end) {
                $compEnd = $this->end;
            }

            // If the item fell out of the time range, we can just skip it.
            if ($compStart > $this->end || $compEnd < $this->start) {
                continue;
            }

            // Going through our existing list of components to see if there's
            // a higher priority component that already fully covers this one.
            foreach ($new as [, $higherStart, $higherEnd]) {
                if (
                    (is_null($higherStart) || $higherStart < $compStart)
                    && (is_null($higherEnd) || $higherEnd > $compEnd)
                ) {
                    // Component is fully covered by a higher priority
                    // component. We can skip this component.
                    continue 2;
                }
            }

            // We're keeping it!
            $new[] = $entry;
        }

        // Lastly, we need to traverse the remaining components and fill in the
        // freebusydata slots.
        //
        // We traverse the components in reverse, because we want the higher
        // priority components to override the lower ones.
        foreach (array_reverse($new) as [$vavail, $vavailStart, $vavailEnd]) {
            $busyType = $vavail->BUSYTYPE instanceof Property ? strtoupper((string) $vavail->BUSYTYPE) : 'BUSY-UNAVAILABLE';

            // Making the component size no larger than the requested free-busy
            // report range.
            if (!$vavailStart || $vavailStart < $this->start) {
                $vavailStart = $this->start;
            }
            if (!$vavailEnd || $vavailEnd > $this->end) {
                $vavailEnd = $this->end;
            }

            // Marking the entire time range of the VAVAILABILITY component as
            // busy.
            $fbData->add(
                $vavailStart->getTimeStamp(),
                $vavailEnd->getTimeStamp(),
                $busyType
            );

            // Looping over the AVAILABLE components.
            foreach ($vavail->select('AVAILABLE') as $available) {
                if (!$available instanceof Available) {
                    continue;
                }
                try {
                    [$availStart, $availEnd] = $available->getEffectiveStartEnd();
                } catch (InvalidDataException) {
                    // An AVAILABLE we cannot place makes no time free.
                    continue;
                }
                $fbData->add(
                    $availStart->getTimeStamp(),
                    $availEnd->getTimeStamp(),
                    'FREE'
                );

                if ($available->RRULE instanceof Property) {
                    // Our favourite thing: recurrence!!

                    $rruleIterator = new Recur\RRuleIterator(
                        $available->RRULE->getValue(),
                        $availStart
                    );
                    $startEndDiff = $availStart->diff($availEnd);
                    $instances = 0;

                    while ($rruleIterator->valid()) {
                        // Bounded like the instances of an event, the
                        // ones before the VAVAILABILITY start included.
                        if (-1 !== Settings::$maxRecurrences && ++$instances > Settings::$maxRecurrences) {
                            throw new Recur\MaxInstancesExceededException('Recurring AVAILABLE components are only allowed to generate '.Settings::$maxRecurrences.' instances');
                        }

                        $recurStart = $rruleIterator->current();
                        if ($recurStart < $vavailStart) {
                            // Fast-forwarding to the VAVAILABILITY start.
                            $rruleIterator->next();
                            continue;
                        }
                        $recurEnd = $recurStart->add($startEndDiff);

                        if ($recurStart > $vavailEnd) {
                            // We're beyond the legal time range.
                            break;
                        }

                        if ($recurEnd > $vavailEnd) {
                            // Truncating the end if it exceeds the
                            // VAVAILABILITY end.
                            $recurEnd = $vavailEnd;
                        }

                        $fbData->add(
                            $recurStart->getTimeStamp(),
                            $recurEnd->getTimeStamp(),
                            'FREE'
                        );

                        $rruleIterator->next();
                    }
                }
            }
        }
    }

    /**
     * Returns the FBTYPE of an event or of one of its instances, or null when
     * it does not take up time.
     */
    private function getFbType(VEvent $event): ?string
    {
        if ('TRANSPARENT' === strtoupper((string) $event->firstProperty('TRANSP'))) {
            return null;
        }

        return match (strtoupper((string) $event->firstProperty('STATUS'))) {
            'CANCELLED' => null,
            'TENTATIVE' => 'BUSY-TENTATIVE',
            default => 'BUSY',
        };
    }

    /**
     * This method takes an array of iCalendar objects and applies its busy
     * times on fbData.
     *
     * @param VCalendar[] $objects
     *
     * @throws InvalidDataException|Recur\MaxInstancesExceededException
     */
    protected function calculateBusy(FreeBusyData $fbData, array $objects): void
    {
        foreach ($objects as $key => $object) {
            // A UID with an override is recurring even if its master has no
            // RRULE or RDATE. Without a master, its first override stands in
            // for it: the iterator yields all the instances of the UID.
            $components = $object->getBaseComponents();
            $masterUids = [];
            foreach ($components as $component) {
                $masterUids[VCalendar::uidOf($component)] = true;
            }
            $overriddenUids = [];
            foreach ($object->select('VEVENT') as $vevent) {
                // A property named VEVENT is filed with them.
                if (!$vevent instanceof Component) {
                    continue;
                }
                $uid = VCalendar::uidOf($vevent);
                if (isset($vevent->{'RECURRENCE-ID'}) && '' !== $uid && !isset($overriddenUids[$uid])) {
                    $overriddenUids[$uid] = true;
                    if (!isset($masterUids[$uid])) {
                        $components[] = $vevent;
                    }
                }
            }

            foreach ($components as $component) {
                switch ($component->name) {
                    case 'VEVENT':
                        /** @var VEvent $component */
                        $times = [];
                        $uid = VCalendar::uidOf($component);

                        try {
                            if (isset($component->RRULE) || isset($component->RDATE) || isset($overriddenUids[$uid])) {
                                if ('' === $uid) {
                                    throw new InvalidDataException('Every VEVENT object must have a UID property');
                                }
                                try {
                                    $iterator = new EventIterator($object, $uid, $this->timeZone);
                                } catch (NoInstancesException) {
                                    // This event is recurring, but it doesn't have a single
                                    // instance. We are skipping this event from the output
                                    // entirely.
                                    unset($this->objects[$key]);
                                    break;
                                }

                                if ($this->start) {
                                    $iterator->fastForward($this->start);
                                }

                                $maxRecurrences = Settings::$maxRecurrences;

                                while ($iterator->valid() && --$maxRecurrences) {
                                    $startTime = $iterator->getDTStart();
                                    if ($this->end && $startTime > $this->end) {
                                        break;
                                    }
                                    $fbType = $this->getFbType($iterator->getCurrentOverride() ?? $component);
                                    if (null !== $fbType) {
                                        $times[] = [
                                            $iterator->getDTStart(),
                                            $iterator->getDTEnd(),
                                            $fbType,
                                        ];
                                    }

                                    $iterator->next();
                                }
                            } else {
                                $fbType = $this->getFbType($component);
                                if (null === $fbType) {
                                    break;
                                }
                                // The class of these properties follows their VALUE parameter.
                                $dtStart = $component->DTSTART;
                                $dtEnd = $component->DTEND;
                                if (!$dtStart instanceof DateTime) {
                                    throw new InvalidDataException('DTSTART must be a date or date-time value');
                                }
                                if (null !== $dtEnd && !$dtEnd instanceof DateTime) {
                                    throw new InvalidDataException('DTEND must be a date or date-time value');
                                }
                                $startTime = $dtStart->getDateTime($this->timeZone);
                                if ($this->end && $startTime > $this->end) {
                                    break;
                                }
                                $endTime = null;
                                if (null !== $dtEnd) {
                                    $endTime = $dtEnd->getDateTime($this->timeZone);
                                } elseif (isset($component->DURATION)) {
                                    if (!$component->DURATION instanceof Property) {
                                        throw new InvalidDataException('DURATION must be a duration value');
                                    }
                                    $duration = DateTimeParser::parseDuration((string) $component->DURATION);
                                    $endTime = clone $startTime;
                                    $endTime = $endTime->add($duration);
                                } elseif (!$dtStart->hasTime()) {
                                    $endTime = clone $startTime;
                                    $endTime = $endTime->modify('+1 day');
                                } else {
                                    // The event had no duration (0 seconds)
                                    break;
                                }
                                if ($endTime <= $startTime) {
                                    // A DTEND or DURATION before DTSTART: the
                                    // event lasts 0 seconds, so it is never busy.
                                    break;
                                }

                                $times[] = [$startTime, $endTime, $fbType];
                            }
                        } catch (InvalidDataException) {
                            // What we cannot place gives no busy time: it must not
                            // hide the instances before it, nor the other events.
                        }

                        foreach ($times as $time) {
                            if ($this->end && $time[0] > $this->end) {
                                break;
                            }
                            if ($this->start && $time[1] < $this->start) {
                                continue;
                            }

                            $fbData->add(
                                $time[0]->getTimeStamp(),
                                $time[1]->getTimeStamp(),
                                $time[2]
                            );
                        }
                        break;

                    case 'VFREEBUSY':
                        /** @var VFreeBusy $component */
                        foreach ($component->select('FREEBUSY') as $freebusy) {
                            $fbType = isset($freebusy['FBTYPE']) ? strtoupper($freebusy['FBTYPE']) : 'BUSY';

                            // Skipping intervals marked as 'free'
                            if ('FREE' === $fbType) {
                                continue;
                            }

                            $values = explode(',', (string) $freebusy);
                            foreach ($values as $value) {
                                $period = explode('/', $value);
                                if (2 !== count($period)) {
                                    // Not a period: it gives no busy time.
                                    continue;
                                }
                                [$startTime, $endTime] = $period;
                                try {
                                    $startTime = DateTimeParser::parseDateTime($startTime);

                                    if (str_starts_with($endTime, 'P') || str_starts_with($endTime, '-P')) {
                                        $duration = DateTimeParser::parseDuration($endTime);
                                        $endTime = clone $startTime;
                                        $endTime = $endTime->add($duration);
                                    } else {
                                        $endTime = DateTimeParser::parseDateTime($endTime);
                                    }
                                } catch (InvalidDataException) {
                                    // A period that does not parse gives no
                                    // busy time.
                                    continue;
                                }

                                if ($this->start && $this->start > $endTime) {
                                    continue;
                                }
                                if ($this->end && $this->end < $startTime) {
                                    continue;
                                }
                                $fbData->add(
                                    $startTime->getTimeStamp(),
                                    $endTime->getTimeStamp(),
                                    $fbType
                                );
                            }
                        }
                        break;
                }
            }
        }
    }

    /**
     * This method takes a FreeBusyData object and generates the VCALENDAR
     * object associated with it.
     *
     * @throws InvalidDataException
     * @throws \Exception
     */
    protected function generateFreeBusyCalendar(FreeBusyData $fbData): VCalendar
    {
        if (null !== $this->baseObject) {
            $calendar = $this->baseObject;
        } else {
            $calendar = new VCalendar();
        }

        $vfreebusy = $calendar->createComponent('VFREEBUSY');
        $calendar->add($vfreebusy);

        if ($this->start) {
            /** @var DateTime $dtstart */
            $dtstart = $calendar->createProperty('DTSTART');
            $dtstart->setDateTime($this->start);
            $vfreebusy->add($dtstart);
        }
        if ($this->end) {
            /** @var DateTime $dtend */
            $dtend = $calendar->createProperty('DTEND');
            $dtend->setDateTime($this->end);
            $vfreebusy->add($dtend);
        }

        $tz = new \DateTimeZone('UTC');
        /** @var DateTime $dtstamp */
        $dtstamp = $calendar->createProperty('DTSTAMP');
        $dtstamp->setDateTime(new \DateTimeImmutable('now', $tz));
        $vfreebusy->add($dtstamp);

        foreach ($fbData->getData() as $busyTime) {
            $busyType = strtoupper((string) $busyTime['type']);

            // Ignoring all the FREE parts, because those are already assumed.
            if ('FREE' === $busyType) {
                continue;
            }

            $busyTime[0] = new \DateTimeImmutable('@'.$busyTime['start'], $tz);
            $busyTime[1] = new \DateTimeImmutable('@'.$busyTime['end'], $tz);

            $prop = $calendar->createProperty(
                'FREEBUSY',
                $busyTime[0]->format('Ymd\\THis\\Z').'/'.$busyTime[1]->format('Ymd\\THis\\Z')
            );

            // Only setting FBTYPE if it's not BUSY, because BUSY is the
            // default anyway.
            if ('BUSY' !== $busyType) {
                $prop['FBTYPE'] = $busyType;
            }
            $vfreebusy->add($prop);
        }

        return $calendar;
    }
}
