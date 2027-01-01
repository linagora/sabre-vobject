<?php

namespace Sabre\VObject\ITip;

use PHPUnit\Framework\Attributes\DataProvider;
use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\Node;
use Sabre\VObject\Reader;
use Sabre\VObject\Settings;

class BrokerProcessReplyTest extends BrokerTester
{
    public function testReplyNoOriginal(): void
    {
        $itip = <<<ICS
BEGIN:VCALENDAR
VERSION:2.0
METHOD:REPLY
BEGIN:VEVENT
SEQUENCE:2
UID:foobar
ATTENDEE;PARTSTAT=ACCEPTED:mailto:foo@example.org
ORGANIZER:mailto:bar@example.org
END:VEVENT
END:VCALENDAR
ICS;

        $old = null;
        $expected = null;

        $this->process($itip, $old, $expected);
    }

    public function testReplyAccept(): void
    {
        $itip = <<<ICS
BEGIN:VCALENDAR
VERSION:2.0
METHOD:REPLY
BEGIN:VEVENT
ATTENDEE;PARTSTAT=ACCEPTED:mailto:foo@example.org
ORGANIZER:mailto:bar@example.org
SEQUENCE:2
UID:foobar
END:VEVENT
END:VCALENDAR
ICS;

        $old = <<<ICS
BEGIN:VCALENDAR
VERSION:2.0
BEGIN:VEVENT
SEQUENCE:2
UID:foobar
ATTENDEE:mailto:foo@example.org
ORGANIZER:mailto:bar@example.org
END:VEVENT
END:VCALENDAR
ICS;

        $expected = <<<ICS
BEGIN:VCALENDAR
VERSION:2.0
BEGIN:VEVENT
SEQUENCE:2
UID:foobar
ATTENDEE;PARTSTAT=ACCEPTED;SCHEDULE-STATUS=2.0:mailto:foo@example.org
ORGANIZER:mailto:bar@example.org
END:VEVENT
END:VCALENDAR
ICS;

        $this->process($itip, $old, $expected);
    }

    public function testReplyWithTz(): void
    {
        $itip = <<<ICS
BEGIN:VCALENDAR
VERSION:2.0
METHOD:REPLY
BEGIN:VTIMEZONE
TZID:(UTC+01:00) Brussels\, Copenhagen\, Madrid\, Paris
BEGIN:DAYLIGHT
TZOFFSETFROM:+0100
TZOFFSETTO:+0200
TZNAME:CEST
DTSTART:19700329T020000
RRULE:FREQ=YEARLY;BYMONTH=3;BYDAY=-1SU
END:DAYLIGHT
BEGIN:STANDARD
TZOFFSETFROM:+0200
TZOFFSETTO:+0100
TZNAME:CET
DTSTART:19701025T030000
RRULE:FREQ=YEARLY;BYMONTH=10;BYDAY=-1SU
END:STANDARD
END:VTIMEZONE
BEGIN:VEVENT
ATTENDEE;PARTSTAT=ACCEPTED:mailto:foo@example.org
ORGANIZER:mailto:bar@example.org
SEQUENCE:2
UID:foobar
DTSTART;TZID="(UTC+01:00) Brussels, Copenhagen, Madrid, Paris":20140716T120000Z
DTEND;TZID="(UTC+01:00) Brussels, Copenhagen, Madrid, Paris":20140716T130000Z
END:VEVENT
END:VCALENDAR
ICS;

        $old = <<<ICS
BEGIN:VCALENDAR
VERSION:2.0
BEGIN:VTIMEZONE
TZID:(UTC+01:00) Brussels\, Copenhagen\, Madrid\, Paris
BEGIN:DAYLIGHT
TZOFFSETFROM:+0100
TZOFFSETTO:+0200
TZNAME:CEST
DTSTART:19700329T020000
RRULE:FREQ=YEARLY;BYMONTH=3;BYDAY=-1SU
END:DAYLIGHT
BEGIN:STANDARD
TZOFFSETFROM:+0200
TZOFFSETTO:+0100
TZNAME:CET
DTSTART:19701025T030000
RRULE:FREQ=YEARLY;BYMONTH=10;BYDAY=-1SU
END:STANDARD
END:VTIMEZONE
BEGIN:VEVENT
SEQUENCE:2
UID:foobar
ATTENDEE:mailto:foo@example.org
ORGANIZER:mailto:bar@example.org
DTSTART;TZID="(UTC+01:00) Brussels, Copenhagen, Madrid, Paris":20140716T120000Z
DTEND;TZID="(UTC+01:00) Brussels, Copenhagen, Madrid, Paris":20140716T130000Z
END:VEVENT
END:VCALENDAR
ICS;

        $expected = <<<ICS
BEGIN:VCALENDAR
VERSION:2.0
BEGIN:VTIMEZONE
TZID:(UTC+01:00) Brussels\, Copenhagen\, Madrid\, Paris
BEGIN:DAYLIGHT
TZOFFSETFROM:+0100
TZOFFSETTO:+0200
TZNAME:CEST
DTSTART:19700329T020000
RRULE:FREQ=YEARLY;BYMONTH=3;BYDAY=-1SU
END:DAYLIGHT
BEGIN:STANDARD
TZOFFSETFROM:+0200
TZOFFSETTO:+0100
TZNAME:CET
DTSTART:19701025T030000
RRULE:FREQ=YEARLY;BYMONTH=10;BYDAY=-1SU
END:STANDARD
END:VTIMEZONE
BEGIN:VEVENT
SEQUENCE:2
UID:foobar
ATTENDEE;PARTSTAT=ACCEPTED;SCHEDULE-STATUS=2.0:mailto:foo@example.org
ORGANIZER:mailto:bar@example.org
DTSTART;TZID="(UTC+01:00) Brussels, Copenhagen, Madrid, Paris":20140716T120000Z
DTEND;TZID="(UTC+01:00) Brussels, Copenhagen, Madrid, Paris":20140716T130000Z
END:VEVENT
END:VCALENDAR
ICS;

        $this->process($itip, $old, $expected);
    }

    public function testReplyRequestStatus(): void
    {
        $itip = <<<ICS
BEGIN:VCALENDAR
VERSION:2.0
METHOD:REPLY
BEGIN:VEVENT
UID:foobar
REQUEST-STATUS:2.3;foo-bar!
ATTENDEE;PARTSTAT=ACCEPTED:mailto:foo@example.org
ORGANIZER:mailto:bar@example.org
SEQUENCE:2
UID:foobar
END:VEVENT
END:VCALENDAR
ICS;

        $old = <<<ICS
BEGIN:VCALENDAR
VERSION:2.0
BEGIN:VEVENT
UID:foobar
SEQUENCE:2
ATTENDEE:mailto:foo@example.org
ORGANIZER:mailto:bar@example.org
END:VEVENT
END:VCALENDAR
ICS;

        $expected = <<<ICS
BEGIN:VCALENDAR
VERSION:2.0
BEGIN:VEVENT
UID:foobar
SEQUENCE:2
ATTENDEE;PARTSTAT=ACCEPTED;SCHEDULE-STATUS=2.3:mailto:foo@example.org
ORGANIZER:mailto:bar@example.org
END:VEVENT
END:VCALENDAR
ICS;

        $this->process($itip, $old, $expected);
    }

    public function testReplyPartyCrasher(): void
    {
        $itip = <<<ICS
BEGIN:VCALENDAR
VERSION:2.0
METHOD:REPLY
BEGIN:VEVENT
ATTENDEE;PARTSTAT=ACCEPTED:mailto:crasher@example.org
ORGANIZER:mailto:bar@example.org
SEQUENCE:2
UID:foobar
END:VEVENT
END:VCALENDAR
ICS;

        $old = <<<ICS
BEGIN:VCALENDAR
VERSION:2.0
BEGIN:VEVENT
SEQUENCE:2
UID:foobar
ATTENDEE:mailto:foo@example.org
ORGANIZER:mailto:bar@example.org
END:VEVENT
END:VCALENDAR
ICS;

        $expected = <<<ICS
BEGIN:VCALENDAR
VERSION:2.0
BEGIN:VEVENT
SEQUENCE:2
UID:foobar
ATTENDEE:mailto:foo@example.org
ORGANIZER:mailto:bar@example.org
ATTENDEE;PARTSTAT=ACCEPTED:mailto:crasher@example.org
END:VEVENT
END:VCALENDAR
ICS;

        $broker = new Broker();
        $broker->acceptPartyCrashers = true;
        $this->process($itip, $old, $expected, $broker);
    }

    public function testReplyExistingExceptionRecurrenceIdInUTC(): void
    {
        $itip = <<<ICS
BEGIN:VCALENDAR
VERSION:2.0
METHOD:REPLY
BEGIN:VEVENT
ATTENDEE;PARTSTAT=ACCEPTED:mailto:foo@example.org
ORGANIZER:mailto:bar@example.org
SEQUENCE:2
RECURRENCE-ID:20140725T040000Z
UID:foobar
END:VEVENT
END:VCALENDAR
ICS;

        $old = <<<ICS
BEGIN:VCALENDAR
VERSION:2.0
BEGIN:VEVENT
SEQUENCE:2
UID:foobar
RRULE:FREQ=DAILY
DTSTART;TZID=America/Toronto:20140724T000000
DTEND;TZID=America/Toronto:20140724T010000
ATTENDEE:mailto:foo@example.org
ORGANIZER:mailto:bar@example.org
END:VEVENT
BEGIN:VEVENT
SEQUENCE:2
UID:foobar
DTSTART;TZID=America/Toronto:20140725T000000
DTEND;TZID=America/Toronto:20140725T010000
ATTENDEE:mailto:foo@example.org
ORGANIZER:mailto:bar@example.org
RECURRENCE-ID;TZID=America/Toronto:20140725T000000
END:VEVENT
END:VCALENDAR
ICS;

        $expected = <<<ICS
BEGIN:VCALENDAR
VERSION:2.0
BEGIN:VEVENT
SEQUENCE:2
UID:foobar
RRULE:FREQ=DAILY
DTSTART;TZID=America/Toronto:20140724T000000
DTEND;TZID=America/Toronto:20140724T010000
ATTENDEE:mailto:foo@example.org
ORGANIZER:mailto:bar@example.org
END:VEVENT
BEGIN:VEVENT
SEQUENCE:2
UID:foobar
DTSTART;TZID=America/Toronto:20140725T000000
DTEND;TZID=America/Toronto:20140725T010000
ATTENDEE;PARTSTAT=ACCEPTED;SCHEDULE-STATUS=2.0:mailto:foo@example.org
ORGANIZER:mailto:bar@example.org
RECURRENCE-ID;TZID=America/Toronto:20140725T000000
END:VEVENT
END:VCALENDAR
ICS;

        $this->process($itip, $old, $expected);
    }

    public function testReplyNewException(): void
    {
        // This is a reply to 1 instance of a recurring event. This should
        // automatically create an exception.
        $itip = <<<ICS
BEGIN:VCALENDAR
VERSION:2.0
METHOD:REPLY
BEGIN:VEVENT
ATTENDEE;PARTSTAT=ACCEPTED:mailto:foo@example.org
ORGANIZER:mailto:bar@example.org
SEQUENCE:2
RECURRENCE-ID:20140725T000000Z
UID:foobar
END:VEVENT
END:VCALENDAR
ICS;

        $old = <<<ICS
BEGIN:VCALENDAR
VERSION:2.0
BEGIN:VEVENT
SEQUENCE:2
UID:foobar
RRULE:FREQ=DAILY
DTSTART:20140724T000000Z
DTEND:20140724T010000Z
ATTENDEE:mailto:foo@example.org
ORGANIZER:mailto:bar@example.org
END:VEVENT
END:VCALENDAR
ICS;

        $expected = <<<ICS
BEGIN:VCALENDAR
VERSION:2.0
BEGIN:VEVENT
SEQUENCE:2
UID:foobar
RRULE:FREQ=DAILY
DTSTART:20140724T000000Z
DTEND:20140724T010000Z
ATTENDEE:mailto:foo@example.org
ORGANIZER:mailto:bar@example.org
END:VEVENT
BEGIN:VEVENT
SEQUENCE:2
UID:foobar
DTSTART:20140725T000000Z
DTEND:20140725T010000Z
ATTENDEE;PARTSTAT=ACCEPTED:mailto:foo@example.org
ORGANIZER:mailto:bar@example.org
RECURRENCE-ID:20140725T000000Z
END:VEVENT
END:VCALENDAR
ICS;

        $this->process($itip, $old, $expected);
    }

    public function testReplyNewExceptionTz(): void
    {
        // This is a reply to 1 instance of a recurring event. This should
        // automatically create an exception.
        $itip = <<<ICS
BEGIN:VCALENDAR
VERSION:2.0
METHOD:REPLY
BEGIN:VEVENT
ATTENDEE;PARTSTAT=ACCEPTED:mailto:foo@example.org
ORGANIZER:mailto:bar@example.org
SEQUENCE:2
RECURRENCE-ID;TZID=America/Toronto:20140725T000000
UID:foobar
END:VEVENT
END:VCALENDAR
ICS;

        $old = <<<ICS
BEGIN:VCALENDAR
VERSION:2.0
BEGIN:VEVENT
SEQUENCE:2
UID:foobar
RRULE:FREQ=DAILY
DTSTART;TZID=America/Toronto:20140724T000000
DTEND;TZID=America/Toronto:20140724T010000
ATTENDEE:mailto:foo@example.org
ORGANIZER:mailto:bar@example.org
END:VEVENT
END:VCALENDAR
ICS;

        $expected = <<<ICS
BEGIN:VCALENDAR
VERSION:2.0
BEGIN:VEVENT
SEQUENCE:2
UID:foobar
RRULE:FREQ=DAILY
DTSTART;TZID=America/Toronto:20140724T000000
DTEND;TZID=America/Toronto:20140724T010000
ATTENDEE:mailto:foo@example.org
ORGANIZER:mailto:bar@example.org
END:VEVENT
BEGIN:VEVENT
SEQUENCE:2
UID:foobar
DTSTART;TZID=America/Toronto:20140725T000000
DTEND;TZID=America/Toronto:20140725T010000
ATTENDEE;PARTSTAT=ACCEPTED:mailto:foo@example.org
ORGANIZER:mailto:bar@example.org
RECURRENCE-ID;TZID=America/Toronto:20140725T000000
END:VEVENT
END:VCALENDAR
ICS;

        $this->process($itip, $old, $expected);
    }

    public function testReplyNewExceptionRecurrenceIdInDifferentTz(): void
    {
        // This is a reply to 1 instance of a recurring event. This should
        // automatically create an exception.
        $itip = <<<ICS
BEGIN:VCALENDAR
VERSION:2.0
METHOD:REPLY
BEGIN:VEVENT
ATTENDEE;PARTSTAT=ACCEPTED:mailto:foo@example.org
ORGANIZER:mailto:bar@example.org
SEQUENCE:2
RECURRENCE-ID;TZID=Asia/Ho_Chi_Minh:20140725T110000
UID:foobar
END:VEVENT
END:VCALENDAR
ICS;

        $old = <<<ICS
BEGIN:VCALENDAR
VERSION:2.0
BEGIN:VEVENT
SEQUENCE:2
UID:foobar
RRULE:FREQ=DAILY
DTSTART;TZID=America/Toronto:20140724T000000
DTEND;TZID=America/Toronto:20140724T010000
ATTENDEE:mailto:foo@example.org
ORGANIZER:mailto:bar@example.org
END:VEVENT
END:VCALENDAR
ICS;

        $expected = <<<ICS
BEGIN:VCALENDAR
VERSION:2.0
BEGIN:VEVENT
SEQUENCE:2
UID:foobar
RRULE:FREQ=DAILY
DTSTART;TZID=America/Toronto:20140724T000000
DTEND;TZID=America/Toronto:20140724T010000
ATTENDEE:mailto:foo@example.org
ORGANIZER:mailto:bar@example.org
END:VEVENT
BEGIN:VEVENT
SEQUENCE:2
UID:foobar
DTSTART;TZID=America/Toronto:20140725T000000
DTEND;TZID=America/Toronto:20140725T010000
ATTENDEE;PARTSTAT=ACCEPTED:mailto:foo@example.org
ORGANIZER:mailto:bar@example.org
RECURRENCE-ID;TZID=America/Toronto:20140725T000000
END:VEVENT
END:VCALENDAR
ICS;

        $this->process($itip, $old, $expected);
    }

    public function testReplyNewExceptionRecurrenceIdInUTC(): void
    {
        // This is a reply to 1 instance of a recurring event. This should
        // automatically create an exception.
        $itip = <<<ICS
BEGIN:VCALENDAR
VERSION:2.0
METHOD:REPLY
BEGIN:VEVENT
ATTENDEE;PARTSTAT=ACCEPTED:mailto:foo@example.org
ORGANIZER:mailto:bar@example.org
SEQUENCE:2
RECURRENCE-ID:20140725T040000Z
UID:foobar
END:VEVENT
END:VCALENDAR
ICS;

        $old = <<<ICS
BEGIN:VCALENDAR
VERSION:2.0
BEGIN:VEVENT
SEQUENCE:2
UID:foobar
RRULE:FREQ=DAILY
DTSTART;TZID=America/Toronto:20140724T000000
DTEND;TZID=America/Toronto:20140724T010000
ATTENDEE:mailto:foo@example.org
ORGANIZER:mailto:bar@example.org
END:VEVENT
END:VCALENDAR
ICS;

        $expected = <<<ICS
BEGIN:VCALENDAR
VERSION:2.0
BEGIN:VEVENT
SEQUENCE:2
UID:foobar
RRULE:FREQ=DAILY
DTSTART;TZID=America/Toronto:20140724T000000
DTEND;TZID=America/Toronto:20140724T010000
ATTENDEE:mailto:foo@example.org
ORGANIZER:mailto:bar@example.org
END:VEVENT
BEGIN:VEVENT
SEQUENCE:2
UID:foobar
DTSTART;TZID=America/Toronto:20140725T000000
DTEND;TZID=America/Toronto:20140725T010000
ATTENDEE;PARTSTAT=ACCEPTED:mailto:foo@example.org
ORGANIZER:mailto:bar@example.org
RECURRENCE-ID;TZID=America/Toronto:20140725T000000
END:VEVENT
END:VCALENDAR
ICS;

        $this->process($itip, $old, $expected);
    }

    public function testReplyPartyCrashCreateException(): void
    {
        // IN this test there's a recurring event that has an exception. The
        // exception is missing the attendee.
        //
        // The attendee party crashes the instance, so it should show up in the
        // resulting object.
        $itip = <<<ICS
BEGIN:VCALENDAR
VERSION:2.0
METHOD:REPLY
BEGIN:VEVENT
ATTENDEE;PARTSTAT=ACCEPTED;CN=Crasher!:mailto:crasher@example.org
ORGANIZER:mailto:bar@example.org
SEQUENCE:2
RECURRENCE-ID:20140725T000000Z
UID:foobar
END:VEVENT
END:VCALENDAR
ICS;

        $old = <<<ICS
BEGIN:VCALENDAR
VERSION:2.0
BEGIN:VEVENT
SEQUENCE:2
UID:foobar
RRULE:FREQ=DAILY
DTSTART:20140724T000000Z
DTEND:20140724T010000Z
ORGANIZER:mailto:bar@example.org
END:VEVENT
END:VCALENDAR
ICS;

        $expected = <<<ICS
BEGIN:VCALENDAR
VERSION:2.0
BEGIN:VEVENT
SEQUENCE:2
UID:foobar
RRULE:FREQ=DAILY
DTSTART:20140724T000000Z
DTEND:20140724T010000Z
ORGANIZER:mailto:bar@example.org
END:VEVENT
BEGIN:VEVENT
SEQUENCE:2
UID:foobar
DTSTART:20140725T000000Z
DTEND:20140725T010000Z
ORGANIZER:mailto:bar@example.org
RECURRENCE-ID:20140725T000000Z
ATTENDEE;PARTSTAT=ACCEPTED;CN=Crasher!:mailto:crasher@example.org
END:VEVENT
END:VCALENDAR
ICS;

        $broker = new Broker();
        $broker->acceptPartyCrashers = true;
        $this->process($itip, $old, $expected, $broker);
    }

    public function testReplyNewExceptionNoMasterEvent(): void
    {
        /**
         * This iTip message would normally create a new exception, but the
         * server is not able to create this new instance, because there's no
         * master event to clone from.
         *
         * This test checks if the message is ignored.
         */
        $itip = <<<ICS
BEGIN:VCALENDAR
VERSION:2.0
METHOD:REPLY
BEGIN:VEVENT
ATTENDEE;PARTSTAT=ACCEPTED;CN=Crasher!:mailto:crasher@example.org
ORGANIZER:mailto:bar@example.org
SEQUENCE:2
RECURRENCE-ID:20140725T000000Z
UID:foobar
END:VEVENT
END:VCALENDAR
ICS;

        $old = <<<ICS
BEGIN:VCALENDAR
VERSION:2.0
BEGIN:VEVENT
SEQUENCE:2
UID:foobar
RRULE:FREQ=DAILY
DTSTART:20140724T000000Z
DTEND:20140724T010000Z
RECURRENCE-ID:20140724T000000Z
ORGANIZER:mailto:bar@example.org
END:VEVENT
END:VCALENDAR
ICS;

        $expected = null;
        $this->process($itip, $old, $expected);
    }

    /**
     * @depends testReplyAccept
     */
    public function testReplyAcceptUpdateRSVP(): void
    {
        $itip = <<<ICS
BEGIN:VCALENDAR
VERSION:2.0
METHOD:REPLY
BEGIN:VEVENT
ATTENDEE;PARTSTAT=ACCEPTED:mailto:foo@example.org
ORGANIZER:mailto:bar@example.org
SEQUENCE:2
UID:foobar
END:VEVENT
END:VCALENDAR
ICS;

        $old = <<<ICS
BEGIN:VCALENDAR
VERSION:2.0
BEGIN:VEVENT
SEQUENCE:2
UID:foobar
ATTENDEE;RSVP=TRUE:mailto:foo@example.org
ORGANIZER:mailto:bar@example.org
END:VEVENT
END:VCALENDAR
ICS;

        $expected = <<<ICS
BEGIN:VCALENDAR
VERSION:2.0
BEGIN:VEVENT
SEQUENCE:2
UID:foobar
ATTENDEE;PARTSTAT=ACCEPTED;SCHEDULE-STATUS=2.0:mailto:foo@example.org
ORGANIZER:mailto:bar@example.org
END:VEVENT
END:VCALENDAR
ICS;

        $this->process($itip, $old, $expected);
    }

    public function testReplyNewExceptionFirstOccurrence(): void
    {
        // This is a reply to 1 instance of a recurring event. This should
        // automatically create an exception.
        $itip = <<<ICS
BEGIN:VCALENDAR
VERSION:2.0
METHOD:REPLY
BEGIN:VEVENT
ATTENDEE;PARTSTAT=ACCEPTED:mailto:foo@example.org
ORGANIZER:mailto:bar@example.org
SEQUENCE:2
RECURRENCE-ID:20140724T000000Z
UID:foobar
END:VEVENT
END:VCALENDAR
ICS;

        $old = <<<ICS
BEGIN:VCALENDAR
VERSION:2.0
BEGIN:VEVENT
SEQUENCE:2
UID:foobar
RRULE:FREQ=DAILY
DTSTART:20140724T000000Z
DTEND:20140724T010000Z
ATTENDEE:mailto:foo@example.org
ORGANIZER:mailto:bar@example.org
END:VEVENT
END:VCALENDAR
ICS;

        $expected = <<<ICS
BEGIN:VCALENDAR
VERSION:2.0
BEGIN:VEVENT
SEQUENCE:2
UID:foobar
RRULE:FREQ=DAILY
DTSTART:20140724T000000Z
DTEND:20140724T010000Z
ATTENDEE:mailto:foo@example.org
ORGANIZER:mailto:bar@example.org
END:VEVENT
BEGIN:VEVENT
SEQUENCE:2
UID:foobar
DTSTART:20140724T000000Z
DTEND:20140724T010000Z
ATTENDEE;PARTSTAT=ACCEPTED:mailto:foo@example.org
ORGANIZER:mailto:bar@example.org
RECURRENCE-ID:20140724T000000Z
END:VEVENT
END:VCALENDAR
ICS;

        $this->process($itip, $old, $expected);
    }

    #[DataProvider('invalidReplyValues')]
    public function testReplyDoesNotStoreInvalidValues(string $replyLines, string $expectedStatus): void
    {
        $stored = Reader::read(
            "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//a//EN\r\nBEGIN:VEVENT\r\nUID:u1\r\n"
            ."DTSTAMP:20260101T000000Z\r\nDTSTART:20260106T100000Z\r\nORGANIZER:mailto:o@example.com\r\n"
            ."ATTENDEE;PARTSTAT=NEEDS-ACTION:mailto:a@example.com\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n"
        );

        $message = new Message();
        $message->uid = 'u1';
        $message->component = 'VEVENT';
        $message->method = 'REPLY';
        $message->sequence = 1;
        $message->sender = 'mailto:a@example.com';
        $message->recipient = 'mailto:o@example.com';
        $message->message = Reader::read(
            "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nMETHOD:REPLY\r\nBEGIN:VEVENT\r\nUID:u1\r\n".$replyLines."END:VEVENT\r\nEND:VCALENDAR\r\n"
        );

        $result = (new Broker())->processMessage($message, $stored);

        self::assertInstanceOf(VCalendar::class, $result);
        self::assertSame([], array_filter($result->validate(Node::PROFILE_CALDAV), fn ($m) => 3 === $m['level']));
        self::assertIsString(json_encode($result->jsonSerialize(), JSON_THROW_ON_ERROR));
        self::assertSame($expectedStatus, (string) $result->VEVENT->ATTENDEE['PARTSTAT']);
    }

    public static function invalidReplyValues(): array
    {
        return [
            'quoted-printable REQUEST-STATUS' => ["ATTENDEE;PARTSTAT=ACCEPTED:mailto:a@example.com\r\nREQUEST-STATUS;ENCODING=QUOTED-PRINTABLE:2=FF0;Success\r\n", 'ACCEPTED'],
            'raw REQUEST-STATUS' => ["ATTENDEE;PARTSTAT=ACCEPTED:mailto:a@example.com\r\nREQUEST-STATUS:2\xFF0;Success\r\n", 'ACCEPTED'],
            'component named REQUEST-STATUS' => ["ATTENDEE;PARTSTAT=ACCEPTED:mailto:a@example.com\r\nBEGIN:REQUEST-STATUS\r\nEND:REQUEST-STATUS\r\n", 'ACCEPTED'],
            'raw PARTSTAT' => ["ATTENDEE;PARTSTAT=ACC\xFFEPTED:mailto:a@example.com\r\n", 'NEEDS-ACTION'],
            'PARTSTAT that is not a token' => ["ATTENDEE;PARTSTAT=\"ACCEPTED\$x\":mailto:a@example.com\r\n", 'NEEDS-ACTION'],
        ];
    }

    public function testReplyKeepsDefaultScheduleStatusForInvalidRequestStatus(): void
    {
        $stored = Reader::read(
            "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nBEGIN:VEVENT\r\nUID:u1\r\nDTSTART:20260106T100000Z\r\n"
            ."ORGANIZER:mailto:o@example.com\r\nATTENDEE:mailto:a@example.com\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n"
        );
        $message = new Message();
        $message->uid = 'u1';
        $message->component = 'VEVENT';
        $message->method = 'REPLY';
        $message->sender = 'mailto:a@example.com';
        $message->recipient = 'mailto:o@example.com';
        $message->message = Reader::read(
            "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nMETHOD:REPLY\r\nBEGIN:VEVENT\r\nUID:u1\r\n"
            ."ATTENDEE;PARTSTAT=ACCEPTED:mailto:a@example.com\r\nREQUEST-STATUS:nope;x\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n"
        );

        $result = (new Broker())->processMessage($message, $stored);

        self::assertInstanceOf(VCalendar::class, $result);
        self::assertSame('2.0', (string) $result->VEVENT->ATTENDEE['SCHEDULE-STATUS']);
    }

    private const CRASHED = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nBEGIN:VEVENT\r\nSEQUENCE:2\r\nUID:foobar\r\n"
        ."RRULE:FREQ=DAILY;COUNT=5\r\nDTSTART:20140724T000000Z\r\nDTEND:20140724T010000Z\r\n"
        ."ORGANIZER:mailto:bar@example.org\r\nATTENDEE:mailto:foo@example.org\r\nEND:VEVENT\r\n"
        ."BEGIN:VEVENT\r\nSEQUENCE:2\r\nUID:foobar\r\nRECURRENCE-ID:20140726T000000Z\r\n"
        ."DTSTART:20140726T000000Z\r\nDTEND:20140726T010000Z\r\n"
        ."ORGANIZER:mailto:bar@example.org\r\nATTENDEE:mailto:foo@example.org\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";

    private static function reply(string $sender, string $recurrenceId): Message
    {
        $message = new Message();
        $message->method = 'REPLY';
        $message->component = 'VEVENT';
        $message->uid = 'foobar';
        $message->sender = $sender;
        $message->senderName = 'Foo';
        $message->recipient = 'mailto:bar@example.org';
        $message->message = Reader::read(
            "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nMETHOD:REPLY\r\nBEGIN:VEVENT\r\nUID:foobar\r\nSEQUENCE:2\r\n$recurrenceId"
            ."ORGANIZER:mailto:bar@example.org\r\nATTENDEE;PARTSTAT=ACCEPTED;CN=Foo:$sender\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n"
        );

        return $message;
    }

    public static function crashedInstances(): array
    {
        return [
            'master' => [''],
            'existing override' => ["RECURRENCE-ID:20140726T000000Z\r\n"],
            'new override' => ["RECURRENCE-ID:20140725T000000Z\r\n"],
        ];
    }

    /**
     * By default a REPLY from someone who is not an attendee must not add
     * them to the organizer's copy.
     */
    #[DataProvider('crashedInstances')]
    public function testReplyFromAPartyCrasherIsRefusedByDefault(string $recurrenceId): void
    {
        $stored = Reader::read(self::CRASHED);
        $before = $stored->serialize();

        try {
            (new Broker())->processMessage(self::reply('mailto:crasher@example.org', $recurrenceId), $stored);
            self::fail('The REPLY of a party crasher was accepted.');
        } catch (ITipException) {
        }

        self::assertSame($before, $stored->serialize());
    }

    #[DataProvider('crashedInstances')]
    public function testReplyFromAnAttendeeInAnotherCaseIsApplied(string $recurrenceId): void
    {
        $result = (new Broker())->processMessage(self::reply('MAILTO:Foo@Example.org', $recurrenceId), Reader::read(self::CRASHED));

        self::assertInstanceOf(VCalendar::class, $result);
        $attendees = [];
        foreach ($result->select('VEVENT') as $vevent) {
            foreach ($vevent->select('ATTENDEE') as $attendee) {
                $attendees[] = $attendee->getValue().' '.$attendee['PARTSTAT'];
            }
        }
        self::assertContains('mailto:foo@example.org ACCEPTED', $attendees);
        foreach ($attendees as $attendee) {
            self::assertStringStartsWith('mailto:foo@example.org', $attendee);
        }
    }

    public function testReplyToSeriesWithoutInstances(): void
    {
        $stored = Reader::read(<<<ICS
BEGIN:VCALENDAR
VERSION:2.0
PRODID:-//test//EN
BEGIN:VEVENT
UID:u1
DTSTAMP:20260101T000000Z
DTSTART:20260105T090000Z
DTEND:20260105T100000Z
RRULE:FREQ=DAILY;COUNT=2
EXDATE:20260105T090000Z,20260106T090000Z
SUMMARY:Daily
ORGANIZER:mailto:o@example.com
ATTENDEE;PARTSTAT=NEEDS-ACTION:mailto:a@example.com
END:VEVENT
END:VCALENDAR
ICS);
        self::assertInstanceOf(VCalendar::class, $stored);
        $before = $stored->serialize();

        $message = new Message();
        $message->method = 'REPLY';
        $message->component = 'VEVENT';
        $message->uid = 'u1';
        $message->sender = 'mailto:a@example.com';
        $message->recipient = 'mailto:o@example.com';
        $message->message = Reader::read(<<<ICS
BEGIN:VCALENDAR
VERSION:2.0
PRODID:-//test//EN
METHOD:REPLY
BEGIN:VEVENT
UID:u1
DTSTAMP:20260101T000000Z
RECURRENCE-ID:20260105T090000Z
ORGANIZER:mailto:o@example.com
ATTENDEE;PARTSTAT=ACCEPTED:mailto:a@example.com
END:VEVENT
END:VCALENDAR
ICS);

        $result = (new Broker())->processMessage($message, $stored);

        // The replied instance does not exist: it is skipped, nothing changes.
        self::assertInstanceOf(VCalendar::class, $result);
        self::assertSame($before, $result->serialize());
    }

    private static function dailySeries(): VCalendar
    {
        $stored = Reader::read(<<<ICS
BEGIN:VCALENDAR
VERSION:2.0
PRODID:-//test//EN
BEGIN:VEVENT
UID:u1
DTSTAMP:20260101T000000Z
DTSTART;TZID=Europe/Paris:20260105T090000
DTEND;TZID=Europe/Paris:20260105T100000
RRULE:FREQ=DAILY
SUMMARY:Daily
ORGANIZER:mailto:o@example.com
ATTENDEE;PARTSTAT=NEEDS-ACTION:mailto:a@example.com
END:VEVENT
END:VCALENDAR
ICS);
        self::assertInstanceOf(VCalendar::class, $stored);

        return $stored;
    }

    /**
     * @param list<string> $recurrenceIds
     */
    private static function replyTo(array $recurrenceIds): Message
    {
        $vevents = '';
        foreach ($recurrenceIds as $recurrenceId) {
            $vevents .= "BEGIN:VEVENT\r\nUID:u1\r\nDTSTAMP:20260101T000000Z\r\nRECURRENCE-ID:".$recurrenceId
                ."\r\nORGANIZER:mailto:o@example.com\r\nATTENDEE;PARTSTAT=ACCEPTED:mailto:a@example.com\r\nEND:VEVENT\r\n";
        }
        $message = new Message();
        $message->method = 'REPLY';
        $message->component = 'VEVENT';
        $message->uid = 'u1';
        $message->sender = 'mailto:a@example.com';
        $message->recipient = 'mailto:o@example.com';
        $message->message = Reader::read("BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//test//EN\r\nMETHOD:REPLY\r\n".$vevents."END:VCALENDAR\r\n");

        return $message;
    }

    /**
     * The series is expanded once for all the replied instances, not once
     * for each: RECURRENCE-IDs that are not instances are skipped.
     */
    public function testReplyWithManyRecurrenceIdsThatAreNotInstances(): void
    {
        $recurrenceIds = ['20260110T080000Z', '20260107T080000Z'];
        for ($i = 0; $i < 3000; ++$i) {
            $recurrenceIds[] = gmdate('Ymd\THis\Z', 1767603600 + 86400 * $i + 60);
        }

        $start = microtime(true);
        $result = (new Broker())->processMessage(self::replyTo($recurrenceIds), self::dailySeries());
        $elapsed = microtime(true) - $start;

        self::assertInstanceOf(VCalendar::class, $result);
        $recurrenceIdsAdded = [];
        foreach ($result->select('VEVENT') as $vevent) {
            if (isset($vevent->{'RECURRENCE-ID'})) {
                $recurrenceIdsAdded[] = $vevent->{'RECURRENCE-ID'}->getDateTime()->format('Ymd\THis');
                self::assertSame('ACCEPTED', (string) $vevent->ATTENDEE['PARTSTAT']);
                self::assertFalse(isset($vevent->RRULE));
            }
        }
        // In the order of the REPLY.
        self::assertSame(['20260110T090000', '20260107T090000'], $recurrenceIdsAdded);
        self::assertLessThan(5, $elapsed);
    }

    public function testReplyAboutMoreInstancesThanASeriesMayHaveIsRefused(): void
    {
        $maxRecurrences = Settings::$maxRecurrences;
        Settings::$maxRecurrences = 3;
        try {
            $this->expectException(ITipException::class);
            (new Broker())->processMessage(
                self::replyTo(['20260105T080000Z', '20260106T080000Z', '20260107T080000Z', '20260108T080000Z']),
                self::dailySeries()
            );
        } finally {
            Settings::$maxRecurrences = $maxRecurrences;
        }
    }

    public function testReplyAboutAsManyInstancesAsASeriesMayHaveIsApplied(): void
    {
        $maxRecurrences = Settings::$maxRecurrences;
        Settings::$maxRecurrences = 3;
        try {
            $result = (new Broker())->processMessage(
                self::replyTo(['20260105T080000Z', '20260106T080000Z', '20260107T080000Z']),
                self::dailySeries()
            );
        } finally {
            Settings::$maxRecurrences = $maxRecurrences;
        }

        self::assertInstanceOf(VCalendar::class, $result);
        self::assertCount(4, $result->select('VEVENT'));
    }

    private const SERIES_WITH_AN_OVERRIDE = <<<ICS
BEGIN:VCALENDAR
VERSION:2.0
PRODID:-//test//EN
BEGIN:VEVENT
UID:u1
DTSTAMP:20260101T000000Z
DTSTART;TZID=Europe/Paris:20260105T090000
DTEND;TZID=Europe/Paris:20260105T100000
RRULE:FREQ=DAILY
EXDATE;TZID=Europe/Paris:20260109T090000
SUMMARY:Daily
ORGANIZER:mailto:o@example.com
ATTENDEE;PARTSTAT=NEEDS-ACTION:mailto:a@example.com
ATTENDEE;PARTSTAT=NEEDS-ACTION:mailto:b@example.com
BEGIN:VALARM
ACTION:DISPLAY
TRIGGER:-PT5M
END:VALARM
END:VEVENT
BEGIN:VEVENT
UID:u1
DTSTAMP:20260101T000000Z
RECURRENCE-ID;TZID=Europe/Paris:20260106T090000
DTSTART;TZID=Europe/Paris:20260106T140000
SUMMARY:Moved
ORGANIZER:mailto:o@example.com
%s
END:VEVENT
END:VCALENDAR
ICS;

    public function testReplyToInstancesOfTheMasterAndToAnOverrideTheSenderDoesNotAttend(): void
    {
        $recurrenceIds = ['20260107T080000Z', '20260108T080000Z', '20260106T080000Z', '20260110T080000Z'];
        $stored = Reader::read(sprintf(self::SERIES_WITH_AN_OVERRIDE, 'ATTENDEE:mailto:a@example.com'));
        self::assertInstanceOf(VCalendar::class, (new Broker())->processMessage(self::replyTo($recurrenceIds), $stored));

        // Attending the master is not attending an override without them.
        $stored = Reader::read(sprintf(self::SERIES_WITH_AN_OVERRIDE, 'ATTENDEE:mailto:b@example.com'));
        $before = $stored->serialize();
        try {
            (new Broker())->processMessage(self::replyTo($recurrenceIds), $stored);
            self::fail('The sender does not attend the override');
        } catch (ITipException) {
            self::assertSame($before, $stored->serialize());
        }
    }

    public function testInstancesAddedByAReplyAreIndependentOfTheMaster(): void
    {
        $stored = Reader::read(sprintf(self::SERIES_WITH_AN_OVERRIDE, 'ATTENDEE:mailto:a@example.com'));
        // 20260109 is excluded, 20260111T0801 is no instance.
        $reply = self::replyTo(['20260108T080000Z', '20260109T080000Z', '20260107T080000Z', '20260111T080100Z']);
        self::assertSame($stored, (new Broker())->processMessage($reply, $stored));

        $events = $stored->select('VEVENT');
        self::assertCount(4, $events);
        self::assertSame('NEEDS-ACTION', (string) $events[0]->ATTENDEE['PARTSTAT']);
        self::assertTrue(isset($events[0]->RRULE, $events[0]->EXDATE));
        foreach ([2 => '20260108T090000', 3 => '20260107T090000'] as $index => $start) {
            $event = $events[$index];
            self::assertSame($stored, $event->parent);
            self::assertSame($start, (string) $event->DTSTART);
            self::assertSame($start, (string) $event->{'RECURRENCE-ID'});
            self::assertSame('Europe/Paris', (string) $event->{'RECURRENCE-ID'}['TZID']);
            self::assertFalse(isset($event->RRULE) || isset($event->EXDATE));
            self::assertSame(['ACCEPTED', 'NEEDS-ACTION'], array_map(
                static fn ($attendee) => (string) $attendee['PARTSTAT'],
                $event->select('ATTENDEE')
            ));
        }

        $master = $events[0]->serialize();
        $other = $events[3]->serialize();
        $events[2]->SUMMARY->setValue('changed');
        $events[2]->ATTENDEE[1]['PARTSTAT'] = 'DECLINED';
        $events[2]->VALARM->TRIGGER->setValue('-PT1H');
        self::assertStringContainsString('SUMMARY:changed', $stored->serialize());
        self::assertSame($master, $events[0]->serialize());
        self::assertSame($other, $events[3]->serialize());
    }

    private const DUPLICATED_EVENTS = <<<ICS
BEGIN:VCALENDAR
VERSION:2.0
PRODID:-//test//EN
BEGIN:VEVENT
UID:dup
DTSTAMP:20260101T000000Z
DTSTART:20260101T100000Z
RRULE:FREQ=DAILY;COUNT=5
ORGANIZER:mailto:o@x
ATTENDEE:mailto:a@x
END:VEVENT
BEGIN:VEVENT
UID:dup
DTSTAMP:20260101T000000Z
%1\$s
DTSTART:20260102T100000Z
ORGANIZER:mailto:o@x
ATTENDEE:mailto:a@x
END:VEVENT
BEGIN:VEVENT
UID:dup
DTSTAMP:20260101T000000Z
%1\$s
DTSTART:20260102T100000Z
ORGANIZER:mailto:o@x
ATTENDEE:mailto:b@x
END:VEVENT
END:VCALENDAR
ICS;

    private static function replyFrom(string $sender, string $recurrenceId): Message
    {
        $message = new Message();
        $message->method = 'REPLY';
        $message->component = 'VEVENT';
        $message->uid = 'dup';
        $message->sender = $sender;
        $message->recipient = 'mailto:o@x';
        $message->message = Reader::read(
            "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nMETHOD:REPLY\r\nBEGIN:VEVENT\r\nUID:dup\r\nDTSTAMP:20260101T000000Z\r\n"
            .$recurrenceId."ORGANIZER:mailto:o@x\r\nATTENDEE;PARTSTAT=ACCEPTED:$sender\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n"
        );

        return $message;
    }

    public static function duplicatedEvents(): array
    {
        return [
            'two overrides of a date' => ['RECURRENCE-ID:20260102T100000Z', "RECURRENCE-ID:20260102T100000Z\r\n"],
            'two masters, reply to the master' => ['RRULE:FREQ=DAILY;COUNT=5', ''],
            'two masters, reply to an instance' => ['RRULE:FREQ=DAILY;COUNT=5', "RECURRENCE-ID:20260103T100000Z\r\n"],
        ];
    }

    /**
     * Attending the last of two events of a date is not attending the first
     * one, which the REPLY would update.
     */
    #[DataProvider('duplicatedEvents')]
    public function testReplyIsCheckedAgainstTheEventItUpdates(string $duplicated, string $recurrenceId): void
    {
        $stored = Reader::read(sprintf(self::DUPLICATED_EVENTS, $duplicated));
        $before = $stored->serialize();

        try {
            (new Broker())->processMessage(self::replyFrom('mailto:b@x', $recurrenceId), $stored);
            self::fail('The REPLY of an attendee of the last event of a date updated the first one.');
        } catch (ITipException) {
        }
        self::assertSame($before, $stored->serialize());

        $result = (new Broker())->processMessage(self::replyFrom('mailto:a@x', $recurrenceId), $stored);
        self::assertInstanceOf(VCalendar::class, $result);
        $attendees = [];
        foreach ($result->select('VEVENT') as $vevent) {
            foreach ($vevent->select('ATTENDEE') as $attendee) {
                $attendees[] = $attendee->getValue().' '.$attendee['PARTSTAT'];
            }
        }
        self::assertContains('mailto:a@x ACCEPTED', $attendees);
        self::assertNotContains('mailto:b@x ACCEPTED', $attendees);
    }

    private const TWO_SERIES = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\n"
        ."BEGIN:VEVENT\r\nUID:%1\$s\r\nDTSTAMP:20260101T000000Z\r\nDTSTART:20260101T100000Z\r\nSUMMARY:first\r\n"
        ."RRULE:FREQ=DAILY;COUNT=5\r\nORGANIZER:mailto:o@x\r\nATTENDEE:mailto:a@x\r\nEND:VEVENT\r\n"
        ."BEGIN:VEVENT\r\nUID:dup\r\nDTSTAMP:20260101T000000Z\r\nDTSTART:20260101T150000Z\r\nSUMMARY:last\r\n"
        ."RRULE:FREQ=DAILY;COUNT=5\r\nORGANIZER:mailto:o@x\r\nATTENDEE:mailto:b@x\r\nEND:VEVENT\r\n"
        ."END:VCALENDAR\r\n";

    /**
     * The new instances are copied from the first master, the one the sender
     * is checked against.
     */
    public function testReplyToAnInstanceIsCopiedFromTheMasterItIsCheckedAgainst(): void
    {
        $stored = Reader::read(sprintf(self::TWO_SERIES, 'dup'));
        (new Broker())->processMessage(self::replyFrom('mailto:a@x', "RECURRENCE-ID:20260103T100000Z\r\n"), $stored);

        $events = $stored->select('VEVENT');
        self::assertCount(3, $events);
        self::assertSame('first', (string) $events[2]->SUMMARY);
        self::assertSame(['mailto:a@x'], array_map(strval(...), $events[2]->select('ATTENDEE')));
        self::assertSame('ACCEPTED', (string) $events[2]->ATTENDEE['PARTSTAT']);
    }

    /**
     * An instance of a series the sender does not attend is not added: neither
     * one of the last of two masters, nor one of the only master with the UID
     * of the REPLY, when the first master has another.
     */
    #[DataProvider('firstMasterUids')]
    public function testReplyToAnInstanceOfAnotherMasterIsIgnored(string $firstUid): void
    {
        $stored = Reader::read(sprintf(self::TWO_SERIES, $firstUid));
        $before = $stored->serialize();
        (new Broker())->processMessage(self::replyFrom('mailto:a@x', "RECURRENCE-ID:20260103T150000Z\r\n"), $stored);

        self::assertSame($before, $stored->serialize());
    }

    public static function firstMasterUids(): array
    {
        return ['same UID' => ['dup'], 'another UID' => ['other']];
    }

    private static function replyWithAttendees(string $recurrenceId, string $attendees): Message
    {
        $reply = self::replyFrom('mailto:a@x', '');
        $reply->message = Reader::read(
            "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nMETHOD:REPLY\r\nBEGIN:VEVENT\r\nUID:dup\r\nDTSTAMP:20260101T000000Z\r\n"
            .$recurrenceId."ORGANIZER:mailto:o@x\r\n$attendees\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n"
        );

        return $reply;
    }

    public static function repliesForSomeoneElse(): array
    {
        $someoneElse = 'ATTENDEE;PARTSTAT=DECLINED:mailto:b@x';

        return [
            'the event' => ['', $someoneElse],
            'an instance' => ["RECURRENCE-ID:20260103T100000Z\r\n", $someoneElse],
            'a component named ATTENDEE' => ['', "BEGIN:ATTENDEE\r\nEND:ATTENDEE"],
        ];
    }

    /**
     * The caller authenticates the sender, not the ATTENDEE of the message:
     * the answer of one is not recorded as the answer of the other.
     */
    #[DataProvider('repliesForSomeoneElse')]
    public function testReplyWithoutItsSenderAsAttendeeIsRefused(string $recurrenceId, string $attendees): void
    {
        $stored = Reader::read(sprintf(self::TWO_SERIES, 'dup'));
        $before = $stored->serialize();

        try {
            (new Broker())->processMessage(self::replyWithAttendees($recurrenceId, $attendees), $stored);
            self::fail('The answer of another attendee was recorded.');
        } catch (ITipException $e) {
            self::assertSame('The sender of the REPLY is not one of its ATTENDEEs.', $e->getMessage());
        }
        self::assertSame($before, $stored->serialize());
    }

    public static function repliesWithOtherAttendees(): array
    {
        $sender = 'ATTENDEE;PARTSTAT=ACCEPTED:mailto:a@x';
        $someoneElse = 'ATTENDEE;PARTSTAT=DECLINED:mailto:b@x';

        return [
            'someone else first' => ["$someoneElse\r\n$sender"],
            'someone else last' => ["$sender\r\n$someoneElse"],
            'a component named ATTENDEE' => ["BEGIN:ATTENDEE\r\nEND:ATTENDEE\r\n$sender"],
        ];
    }

    /**
     * Some clients list all the attendees of the event: only the answer of the
     * sender is recorded, wherever it is.
     */
    #[DataProvider('repliesWithOtherAttendees')]
    public function testOnlyTheAnswerOfTheSenderIsRecorded(string $attendees): void
    {
        $stored = Reader::read(
            "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nBEGIN:VEVENT\r\nUID:dup\r\nDTSTART:20260101T100000Z\r\nORGANIZER:mailto:o@x\r\n"
            ."ATTENDEE;PARTSTAT=NEEDS-ACTION:mailto:b@x\r\nATTENDEE;PARTSTAT=NEEDS-ACTION:mailto:a@x\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n"
        );
        $updated = (new Broker())->processMessage(self::replyWithAttendees('', $attendees), $stored);

        $partstats = [];
        foreach ($updated->VEVENT->ATTENDEE as $attendee) {
            $partstats[(string) $attendee] = (string) $attendee['PARTSTAT'];
        }
        self::assertSame(['mailto:b@x' => 'NEEDS-ACTION', 'mailto:a@x' => 'ACCEPTED'], $partstats);
    }
}
