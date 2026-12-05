<?php

namespace Sabre\VObject\Recur\EventIterator;

use PHPUnit\Framework\TestCase;
use Sabre\VObject\Reader;
use Sabre\VObject\Recur\MaxInstancesExceededException;
use Sabre\VObject\Settings;

class MaxInstancesTest extends TestCase
{
    public function testExceedMaxRecurrences(): void
    {
        $this->expectException(MaxInstancesExceededException::class);
        $input = <<<ICS
BEGIN:VCALENDAR
VERSION:2.0
BEGIN:VEVENT
UID:foobar
DTSTART:20140803T120000Z
RRULE:FREQ=WEEKLY
SUMMARY:Original
END:VEVENT
END:VCALENDAR
ICS;

        $temp = Settings::$maxRecurrences;
        Settings::$maxRecurrences = 4;
        try {
            $vcal = Reader::read($input);
            $vcal->expand(new \DateTime('2014-08-01'), new \DateTime('2014-09-01'));
        } finally {
            Settings::$maxRecurrences = $temp;
        }
    }

    /**
     * The instants of a sub-daily rule that an all-day event skips (they
     * fall on a day it already has) count toward the limit: without that,
     * FREQ=SECONDLY would walk 86400 of them per instance, uncounted.
     */
    public function testAllDaySubDailyRuleCountsTheSkippedInstants(): void
    {
        $input = <<<ICS
BEGIN:VCALENDAR
VERSION:2.0
BEGIN:VEVENT
UID:foobar
DTSTART;VALUE=DATE:20140803
RRULE:FREQ=SECONDLY
END:VEVENT
END:VCALENDAR
ICS;

        $temp = Settings::$maxRecurrences;
        Settings::$maxRecurrences = 100;
        try {
            $vcal = Reader::read($input);
            $vcal->expand(new \DateTime('2014-08-01'), new \DateTime('2014-09-01'));
            self::fail('The limit on instances is not reached.');
        } catch (MaxInstancesExceededException) {
            self::addToAssertionCount(1);
        } finally {
            Settings::$maxRecurrences = $temp;
        }
    }
}
