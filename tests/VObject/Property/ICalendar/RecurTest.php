<?php

namespace Sabre\VObject\Property\ICalendar;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\InvalidDataException;
use Sabre\VObject\Node;
use Sabre\VObject\Reader;

class RecurTest extends TestCase
{
    use \Sabre\VObject\PHPUnitAssertions;

    public function testParts(): void
    {
        $vcal = new VCalendar();
        $recur = $vcal->add('RRULE', 'FREQ=Daily');

        self::assertInstanceOf(Recur::class, $recur);

        self::assertEquals(['FREQ' => 'DAILY'], $recur->getParts());
        $recur->setParts(['freq' => 'MONTHLY']);

        self::assertEquals(['FREQ' => 'MONTHLY'], $recur->getParts());
    }

    public function testSetValueBadVal(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $vcal = new VCalendar();
        $recur = $vcal->add('RRULE', 'FREQ=Daily');
        $recur->setValue(new \Exception());
    }

    public function testSetValueWithCount(): void
    {
        $vcal = new VCalendar();
        $recur = $vcal->add('RRULE', 'FREQ=Daily');
        $recur->setValue(['COUNT' => 3]);
        self::assertEquals(3, $recur->getParts()['COUNT']);
    }

    public function testGetJSONWithCount(): void
    {
        $input = 'BEGIN:VCALENDAR
BEGIN:VEVENT
UID:908d53c0-e1a3-4883-b69f-530954d6bd62
TRANSP:OPAQUE
DTSTART;TZID=Europe/Berlin:20160301T150000
DTEND;TZID=Europe/Berlin:20160301T170000
SUMMARY:test
RRULE:FREQ=DAILY;COUNT=3
ORGANIZER;CN=robert pipo:mailto:robert@example.org
END:VEVENT
END:VCALENDAR
';

        $vcal = Reader::read($input);
        $rrule = $vcal->VEVENT->RRULE;
        $count = $rrule->getJsonValue()[0]['count'];
        self::assertTrue(is_int($count));
        self::assertEquals(3, $count);
    }

    public function testSetSubParts(): void
    {
        $vcal = new VCalendar();
        $recur = $vcal->add('RRULE', ['FREQ' => 'DAILY', 'BYDAY' => 'mo,tu', 'BYMONTH' => [0, 1]]);

        self::assertEquals([
            'FREQ' => 'DAILY',
            'BYDAY' => ['MO', 'TU'],
            'BYMONTH' => [0, 1],
        ], $recur->getParts());
    }

    public function testGetJSONWithUntil(): void
    {
        $input = 'BEGIN:VCALENDAR
BEGIN:VEVENT
UID:908d53c0-e1a3-4883-b69f-530954d6bd62
TRANSP:OPAQUE
DTSTART;TZID=Europe/Berlin:20160301T150000
DTEND;TZID=Europe/Berlin:20160301T170000
SUMMARY:test
RRULE:FREQ=DAILY;UNTIL=20160305T230000Z
ORGANIZER;CN=robert pipo:mailto:robert@example.org
END:VEVENT
END:VCALENDAR
';

        $vcal = Reader::read($input);
        $rrule = $vcal->VEVENT->RRULE;
        $untilJsonString = $rrule->getJsonValue()[0]['until'];
        self::assertEquals('2016-03-05T23:00:00Z', $untilJsonString);
    }

    public function testValidateStripEmpties(): void
    {
        $input = 'BEGIN:VCALENDAR
VERSION:2.0
PRODID:foobar
BEGIN:VEVENT
UID:908d53c0-e1a3-4883-b69f-530954d6bd62
TRANSP:OPAQUE
DTSTART;TZID=Europe/Berlin:20160301T150000
DTEND;TZID=Europe/Berlin:20160301T170000
SUMMARY:test
RRULE:FREQ=DAILY;BYMONTH=;UNTIL=20160305T230000Z
ORGANIZER;CN=robert pipo:mailto:robert@example.org
DTSTAMP:20160312T183800Z
END:VEVENT
END:VCALENDAR
';

        $vcal = Reader::read($input);
        self::assertCount(
            1,
            $vcal->validate()
        );
        self::assertCount(
            1,
            $vcal->validate($vcal::REPAIR)
        );

        $expected = 'BEGIN:VCALENDAR
VERSION:2.0
PRODID:foobar
BEGIN:VEVENT
UID:908d53c0-e1a3-4883-b69f-530954d6bd62
TRANSP:OPAQUE
DTSTART;TZID=Europe/Berlin:20160301T150000
DTEND;TZID=Europe/Berlin:20160301T170000
SUMMARY:test
RRULE:FREQ=DAILY;UNTIL=20160305T230000Z
ORGANIZER;CN=robert pipo:mailto:robert@example.org
DTSTAMP:20160312T183800Z
END:VEVENT
END:VCALENDAR
';

        self::assertVObjectEqualsVObject(
            $expected,
            $vcal
        );
    }

    public function testValidateStripNoFreq(): void
    {
        $input = 'BEGIN:VCALENDAR
VERSION:2.0
PRODID:foobar
BEGIN:VEVENT
UID:908d53c0-e1a3-4883-b69f-530954d6bd62
TRANSP:OPAQUE
DTSTART;TZID=Europe/Berlin:20160301T150000
DTEND;TZID=Europe/Berlin:20160301T170000
SUMMARY:test
RRULE:UNTIL=20160305T230000Z
ORGANIZER;CN=robert pipo:mailto:robert@example.org
DTSTAMP:20160312T183800Z
END:VEVENT
END:VCALENDAR
';

        $vcal = Reader::read($input);
        self::assertCount(
            1,
            $vcal->validate()
        );
        self::assertCount(
            1,
            $vcal->validate($vcal::REPAIR)
        );

        $expected = 'BEGIN:VCALENDAR
VERSION:2.0
PRODID:foobar
BEGIN:VEVENT
UID:908d53c0-e1a3-4883-b69f-530954d6bd62
TRANSP:OPAQUE
DTSTART;TZID=Europe/Berlin:20160301T150000
DTEND;TZID=Europe/Berlin:20160301T170000
SUMMARY:test
ORGANIZER;CN=robert pipo:mailto:robert@example.org
DTSTAMP:20160312T183800Z
END:VEVENT
END:VCALENDAR
';

        self::assertVObjectEqualsVObject(
            $expected,
            $vcal
        );
    }

    public function testUnrepairableRRule(): void
    {
        $this->expectException(InvalidDataException::class);
        $calendar = new VCalendar();
        $property = $calendar->createProperty('RRULE', 'IAmNotARRule');
        $property->validate(Node::REPAIR);
    }

    public function testValidateInvalidByMonthRruleWithRepair(): void
    {
        $calendar = new VCalendar();
        $property = $calendar->createProperty('RRULE', 'FREQ=YEARLY;COUNT=6;BYMONTHDAY=24;BYMONTH=0');
        $result = $property->validate(Node::REPAIR);

        self::assertCount(1, $result);
        self::assertEquals('BYMONTH in RRULE must have value(s) between 1 and 12!', $result[0]['message']);
        self::assertEquals(1, $result[0]['level']);
        self::assertEquals('FREQ=YEARLY;COUNT=6;BYMONTHDAY=24', $property->getValue());
    }

    public function testValidateInvalidByMonthRruleWithoutRepair(): void
    {
        $calendar = new VCalendar();
        $property = $calendar->createProperty('RRULE', 'FREQ=YEARLY;COUNT=6;BYMONTHDAY=24;BYMONTH=0');
        $result = $property->validate();

        self::assertCount(1, $result);
        self::assertEquals('BYMONTH in RRULE must have value(s) between 1 and 12!', $result[0]['message']);
        self::assertEquals(3, $result[0]['level']);
        self::assertEquals('FREQ=YEARLY;COUNT=6;BYMONTHDAY=24;BYMONTH=0', $property->getValue());
    }

    public function testValidateInvalidByMonthRruleWithRepair2(): void
    {
        $calendar = new VCalendar();
        $property = $calendar->createProperty('RRULE', 'FREQ=YEARLY;COUNT=6;BYMONTHDAY=24;BYMONTH=bla');
        $result = $property->validate(Node::REPAIR);

        self::assertCount(1, $result);
        self::assertEquals('BYMONTH in RRULE must have value(s) between 1 and 12!', $result[0]['message']);
        self::assertEquals(1, $result[0]['level']);
        self::assertEquals('FREQ=YEARLY;COUNT=6;BYMONTHDAY=24', $property->getValue());
    }

    public function testValidateInvalidByMonthRruleWithoutRepair2(): void
    {
        $calendar = new VCalendar();
        $property = $calendar->createProperty('RRULE', 'FREQ=YEARLY;COUNT=6;BYMONTHDAY=24;BYMONTH=bla');
        $result = $property->validate();

        self::assertCount(1, $result);
        self::assertEquals('BYMONTH in RRULE must have value(s) between 1 and 12!', $result[0]['message']);
        self::assertEquals(3, $result[0]['level']);
        // Without repair the invalid BYMONTH is still there, but the value is changed to uppercase
        self::assertEquals('FREQ=YEARLY;COUNT=6;BYMONTHDAY=24;BYMONTH=BLA', $property->getValue());
    }

    public function testValidateInvalidByMonthRruleValue14WithRepair(): void
    {
        $calendar = new VCalendar();
        $property = $calendar->createProperty('RRULE', 'FREQ=YEARLY;COUNT=6;BYMONTHDAY=24;BYMONTH=14');
        $result = $property->validate(Node::REPAIR);

        self::assertCount(1, $result);
        self::assertEquals('BYMONTH in RRULE must have value(s) between 1 and 12!', $result[0]['message']);
        self::assertEquals(1, $result[0]['level']);
        self::assertEquals('FREQ=YEARLY;COUNT=6;BYMONTHDAY=24', $property->getValue());
    }

    public function testValidateInvalidByMonthRruleMultipleWithRepair(): void
    {
        $calendar = new VCalendar();
        $property = $calendar->createProperty('RRULE', 'FREQ=YEARLY;COUNT=6;BYMONTHDAY=24;BYMONTH=0,1,2,3,4,14');
        $result = $property->validate(Node::REPAIR);

        self::assertCount(2, $result);
        self::assertEquals('BYMONTH in RRULE must have value(s) between 1 and 12!', $result[0]['message']);
        self::assertEquals(1, $result[0]['level']);
        self::assertEquals('BYMONTH in RRULE must have value(s) between 1 and 12!', $result[1]['message']);
        self::assertEquals(1, $result[1]['level']);
        self::assertEquals('FREQ=YEARLY;COUNT=6;BYMONTHDAY=24;BYMONTH=1,2,3,4', $property->getValue());
    }

    public function testValidateOneOfManyInvalidByMonthRruleWithRepair(): void
    {
        $calendar = new VCalendar();
        $property = $calendar->createProperty('RRULE', 'FREQ=YEARLY;COUNT=6;BYMONTHDAY=24;BYMONTH=bla,3,foo');
        $result = $property->validate(Node::REPAIR);

        self::assertCount(2, $result);
        self::assertEquals('BYMONTH in RRULE must have value(s) between 1 and 12!', $result[0]['message']);
        self::assertEquals(1, $result[0]['level']);
        self::assertEquals('BYMONTH in RRULE must have value(s) between 1 and 12!', $result[1]['message']);
        self::assertEquals(1, $result[1]['level']);
        self::assertEquals('FREQ=YEARLY;COUNT=6;BYMONTHDAY=24;BYMONTH=3', $property->getValue());
    }

    public function testValidateValidByMonthRrule(): void
    {
        $calendar = new VCalendar();
        $property = $calendar->createProperty('RRULE', 'FREQ=YEARLY;COUNT=6;BYMONTHDAY=24;BYMONTH=2,3');
        self::assertEquals('FREQ=YEARLY;COUNT=6;BYMONTHDAY=24;BYMONTH=2,3', $property->getValue());
    }

    /**
     * test for issue #336.
     */
    public function testValidateRruleBySecondZero(): void
    {
        $calendar = new VCalendar();
        $property = $calendar->createProperty('RRULE', 'FREQ=DAILY;BYHOUR=10;BYMINUTE=30;BYSECOND=0;UNTIL=20150616T153000Z');
        $result = $property->validate(Node::REPAIR);

        // There should be 0 warnings and the value should be unchanged
        self::assertEmpty($result);
        self::assertEquals('FREQ=DAILY;BYHOUR=10;BYMINUTE=30;BYSECOND=0;UNTIL=20150616T153000Z', $property->getValue());
    }

    #[DataProvider('rulesRRuleIteratorRejects')]
    public function testValidateRejectsWhatRRuleIteratorRejects(string $rule): void
    {
        $vcal = Reader::read("BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//a//EN\r\nBEGIN:VEVENT\r\nUID:a\r\n"
            ."DTSTAMP:20260101T000000Z\r\nDTSTART:20260301T100000Z\r\nRRULE:$rule\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n");
        self::assertSame([3], array_column($vcal->validate(Node::PROFILE_CALDAV), 'level'));
        self::assertSame([3], array_column($vcal->validate(Node::PROFILE_CALDAV | Node::REPAIR), 'level'));
    }

    public static function rulesRRuleIteratorRejects(): array
    {
        return [['FREQ=WEEKLY;INTERVAL=0'], ['FREQ=DAILY;COUNT=0'], ['FREQ=FORTNIGHTLY'],
            ['FREQ=MONTHLY;BYMONTHDAY=40'], ['FREQ=MONTHLY;BYDAY=XX'], ['FREQ=MONTHLY;BYMONTHDAYBYSETPOS=-1'],
            ['FREQ=DAILY;UNTIL=6'], ['FREQ=WEEKLY;WKST=0'], ['FREQ=DAILY;BYHOUR=24'], ['FREQ=DAILY,WEEKLY'],
            ['FREQ=DAILY;COUNT=3?'], ['FREQ=MONTHLY;BYSETPOS=400;BYDAY=MO'],
            ['FREQ=DAILY;UNTIL=P1D'], ['FREQ=DAILY;UNTIL=-P1D'], ['FREQ=DAILY;UNTIL=P']];
    }

    public function testValidateReportsIteratorProblemOnceWithoutRepair(): void
    {
        $calendar = new VCalendar();
        $property = $calendar->createProperty('RRULE', 'FREQ=YEARLY;BYMONTH=13;INTERVAL=0');
        self::assertSame([3], array_column($property->validate(), 'level'));
    }

    public function testValidateChecksTheRepairedRule(): void
    {
        $calendar = new VCalendar();
        $property = $calendar->createProperty('RRULE', 'FREQ=YEARLY;BYMONTH=13;COUNT=3');
        self::assertSame([1], array_column($property->validate(Node::REPAIR), 'level'));

        $property = $calendar->createProperty('RRULE', 'FREQ=YEARLY;BYMONTH=13;INTERVAL=0');
        self::assertSame([1, 3], array_column($property->validate(Node::REPAIR), 'level'));
    }

    public function testValidateValidByWeekNoWithRepair(): void
    {
        $calendar = new VCalendar();
        $property = $calendar->createProperty('RRULE', 'FREQ=YEARLY;COUNT=6;BYWEEKNO=11');
        $result = $property->validate(Node::REPAIR);

        self::assertCount(0, $result);
        self::assertEquals('FREQ=YEARLY;COUNT=6;BYWEEKNO=11', $property->getValue());
    }

    public function testValidateInvalidByWeekNoWithRepair(): void
    {
        $calendar = new VCalendar();
        $property = $calendar->createProperty('RRULE', 'FREQ=YEARLY;COUNT=6;BYWEEKNO=55;BYDAY=WE');
        $result = $property->validate(Node::REPAIR);

        self::assertCount(1, $result);
        self::assertEquals('BYWEEKNO in RRULE must have value(s) from -53 to -1, or 1 to 53!', $result[0]['message']);
        self::assertEquals(1, $result[0]['level']);
        self::assertEquals('FREQ=YEARLY;COUNT=6;BYDAY=WE', $property->getValue());
    }

    public function testValidateMultipleInvalidByWeekNoWithRepair(): void
    {
        $calendar = new VCalendar();
        $property = $calendar->createProperty('RRULE', 'FREQ=YEARLY;COUNT=6;BYWEEKNO=55,2,-80;BYDAY=WE');
        $result = $property->validate(Node::REPAIR);

        self::assertCount(2, $result);
        self::assertEquals('BYWEEKNO in RRULE must have value(s) from -53 to -1, or 1 to 53!', $result[0]['message']);
        self::assertEquals(1, $result[0]['level']);
        self::assertEquals('BYWEEKNO in RRULE must have value(s) from -53 to -1, or 1 to 53!', $result[1]['message']);
        self::assertEquals(1, $result[1]['level']);
        self::assertEquals('FREQ=YEARLY;COUNT=6;BYWEEKNO=2;BYDAY=WE', $property->getValue());
    }

    public function testValidateAllInvalidByWeekNoWithRepair(): void
    {
        $calendar = new VCalendar();
        $property = $calendar->createProperty('RRULE', 'FREQ=YEARLY;COUNT=6;BYWEEKNO=55,-80;BYDAY=WE');
        $result = $property->validate(Node::REPAIR);

        self::assertCount(2, $result);
        self::assertEquals('BYWEEKNO in RRULE must have value(s) from -53 to -1, or 1 to 53!', $result[0]['message']);
        self::assertEquals(1, $result[0]['level']);
        self::assertEquals('BYWEEKNO in RRULE must have value(s) from -53 to -1, or 1 to 53!', $result[1]['message']);
        self::assertEquals(1, $result[1]['level']);
        self::assertEquals('FREQ=YEARLY;COUNT=6;BYDAY=WE', $property->getValue());
    }

    public function testValidateInvalidByWeekNoWithoutRepair(): void
    {
        $calendar = new VCalendar();
        $property = $calendar->createProperty('RRULE', 'FREQ=YEARLY;COUNT=6;BYWEEKNO=55;BYDAY=WE');
        $result = $property->validate();

        self::assertCount(1, $result);
        self::assertEquals('BYWEEKNO in RRULE must have value(s) from -53 to -1, or 1 to 53!', $result[0]['message']);
        self::assertEquals(3, $result[0]['level']);
        self::assertEquals('FREQ=YEARLY;COUNT=6;BYWEEKNO=55;BYDAY=WE', $property->getValue());
    }

    public function testValidateValidByYearDayWithRepair(): void
    {
        $calendar = new VCalendar();
        $property = $calendar->createProperty('RRULE', 'FREQ=YEARLY;COUNT=6;BYYEARDAY=119');
        $result = $property->validate(Node::REPAIR);

        self::assertCount(0, $result);
        self::assertEquals('FREQ=YEARLY;COUNT=6;BYYEARDAY=119', $property->getValue());
    }

    public function testValidateInvalidByYearDayWithRepair(): void
    {
        $calendar = new VCalendar();
        $property = $calendar->createProperty('RRULE', 'FREQ=YEARLY;COUNT=6;BYYEARDAY=367;BYDAY=WE');
        $result = $property->validate(Node::REPAIR);

        self::assertCount(1, $result);
        self::assertEquals('BYYEARDAY in RRULE must have value(s) from -366 to -1, or 1 to 366!', $result[0]['message']);
        self::assertEquals(1, $result[0]['level']);
        self::assertEquals('FREQ=YEARLY;COUNT=6;BYDAY=WE', $property->getValue());
    }

    public function testValidateMultipleInvalidByYearDayWithRepair(): void
    {
        $calendar = new VCalendar();
        $property = $calendar->createProperty('RRULE', 'FREQ=YEARLY;COUNT=6;BYYEARDAY=380,2,-390;BYDAY=WE');
        $result = $property->validate(Node::REPAIR);

        self::assertCount(2, $result);
        self::assertEquals('BYYEARDAY in RRULE must have value(s) from -366 to -1, or 1 to 366!', $result[0]['message']);
        self::assertEquals(1, $result[0]['level']);
        self::assertEquals('BYYEARDAY in RRULE must have value(s) from -366 to -1, or 1 to 366!', $result[1]['message']);
        self::assertEquals(1, $result[1]['level']);
        self::assertEquals('FREQ=YEARLY;COUNT=6;BYYEARDAY=2;BYDAY=WE', $property->getValue());
    }

    public function testValidateAllInvalidByYearDayWithRepair(): void
    {
        $calendar = new VCalendar();
        $property = $calendar->createProperty('RRULE', 'FREQ=YEARLY;COUNT=6;BYYEARDAY=455,-480;BYDAY=WE');
        $result = $property->validate(Node::REPAIR);

        self::assertCount(2, $result);
        self::assertEquals('BYYEARDAY in RRULE must have value(s) from -366 to -1, or 1 to 366!', $result[0]['message']);
        self::assertEquals(1, $result[0]['level']);
        self::assertEquals('BYYEARDAY in RRULE must have value(s) from -366 to -1, or 1 to 366!', $result[1]['message']);
        self::assertEquals(1, $result[1]['level']);
        self::assertEquals('FREQ=YEARLY;COUNT=6;BYDAY=WE', $property->getValue());
    }

    public function testValidateInvalidByYearDayWithoutRepair(): void
    {
        $calendar = new VCalendar();
        $property = $calendar->createProperty('RRULE', 'FREQ=YEARLY;COUNT=6;BYYEARDAY=380;BYDAY=WE');
        $result = $property->validate();

        self::assertCount(1, $result);
        self::assertEquals('BYYEARDAY in RRULE must have value(s) from -366 to -1, or 1 to 366!', $result[0]['message']);
        self::assertEquals(3, $result[0]['level']);
        self::assertEquals('FREQ=YEARLY;COUNT=6;BYYEARDAY=380;BYDAY=WE', $property->getValue());
    }

    public function testDateUntilJsonSerializeKeepsDate(): void
    {
        $vcal = Reader::read("BEGIN:VCALENDAR\r\nBEGIN:VEVENT\r\nUID:a\r\nDTSTART;VALUE=DATE:20260105\r\n"
            ."RRULE:FREQ=WEEKLY;UNTIL=20261231\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n");
        $rrule = $vcal->VEVENT->RRULE;
        self::assertSame('2026-12-31', $rrule->getJsonValue()[0]['until']);

        $copy = clone $rrule;
        $copy->setJsonValue($rrule->getJsonValue());
        self::assertSame('20261231', $copy->getParts()['UNTIL']);
    }

    public function testRepairRemovingRuleWithoutFreqDropsItsSevereMessages(): void
    {
        $calendar = Reader::read(
            "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//test//EN\r\nBEGIN:VEVENT\r\n"
            ."UID:a\r\nDTSTAMP:20260101T000000Z\r\nDTSTART:20260101T100000Z\r\n"
            ."RRULE;ENCODING=X:\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n"
        );
        self::assertInstanceOf(VCalendar::class, $calendar);
        $messages = $calendar->validate(Node::PROFILE_CALDAV | Node::REPAIR);

        self::assertNull($calendar->VEVENT->RRULE);
        self::assertSame(['FREQ is required in RRULE'], array_column($messages, 'message'));
        self::assertSame([1], array_column($messages, 'level'));
    }

    public function testRepairOfARuleWithoutFreqRemovesIt(): void
    {
        $calendar = new VCalendar();
        $event = $calendar->add('VEVENT', ['RRULE' => 'FREQ=DAILY']);
        $rule = $event->add('RRULE', 'COUNT=2');

        self::assertSame([3], array_column($rule->validate(), 'level'));
        self::assertCount(2, $event->select('RRULE'));

        self::assertSame([1], array_column($rule->validate(Node::REPAIR), 'level'));
        self::assertSame(['FREQ=DAILY'], array_map(strval(...), $event->select('RRULE')));
    }

    /**
     * The name is repaired first, and the property created for it removed.
     */
    public function testRepairOfARuleWithoutFreqAndAnInvalidName(): void
    {
        $calendar = new VCalendar();
        $event = $calendar->add('VEVENT', ['RRULE' => 'FREQ=DAILY']);
        $event->add('RRULE@', 'COUNT=2');
        $messages = $calendar->validate(Node::REPAIR);

        self::assertContains('FREQ is required in RRULE', array_column($messages, 'message'));
        self::assertSame(['FREQ=DAILY'], array_map(strval(...), array_values($event->select('RRULE'))));
        self::assertSame([], $event->select('RRULE@'));
    }

    public function testValidateOfASubclassIsCalled(): void
    {
        $calendar = new VCalendar();
        $event = $calendar->add('VEVENT', ['RRULE' => 'FREQ=DAILY']);
        $event->add(new class($calendar, 'RRULE', 'COUNT=2') extends Recur {
            public function validate(int $options = 0): array
            {
                return [['level' => 2, 'message' => 'custom', 'node' => $this], ...parent::validate($options)];
            }
        });
        $messages = array_column($calendar->validate(Node::REPAIR), 'message');

        self::assertContains('custom', $messages);
        self::assertContains('FREQ is required in RRULE', $messages);
        self::assertSame(['FREQ=DAILY'], array_map(strval(...), array_values($event->select('RRULE'))));
    }
}
