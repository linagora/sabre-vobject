<?php

namespace Sabre\VObject\ITip;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\Reader;

/**
 * A REQUEST or CANCEL of the organizer that is older than the stored event,
 * delivered late or sent again by someone who received it.
 */
class BrokerProcessOlderMessageTest extends TestCase
{
    private const MASTER = '';
    private const OVERRIDE = 'RECURRENCE-ID:20260103T100000Z';

    private static function event(string $recurrenceId, ?int $sequence, ?string $dtStamp, string $summary, string $more = ''): string
    {
        return "BEGIN:VEVENT\r\nUID:x\r\nDTSTART:20260101T100000Z\r\nORGANIZER:mailto:o@x\r\nSUMMARY:$summary\r\n"
            .(self::MASTER === $recurrenceId ? "RRULE:FREQ=DAILY;COUNT=5\r\n" : "$recurrenceId\r\n")
            .(null === $sequence ? '' : "SEQUENCE:$sequence\r\n")
            .(null === $dtStamp ? '' : "DTSTAMP:$dtStamp\r\n")
            .$more."END:VEVENT\r\n";
    }

    private static function calendar(string $events): VCalendar
    {
        $calendar = Reader::read("BEGIN:VCALENDAR\r\nVERSION:2.0\r\n{$events}END:VCALENDAR\r\n");
        self::assertInstanceOf(VCalendar::class, $calendar);

        return $calendar;
    }

    private static function message(string $method, string $events): Message
    {
        $message = new Message();
        $message->method = $method;
        $message->component = 'VEVENT';
        $message->uid = 'x';
        $message->sender = 'mailto:o@x';
        $message->recipient = 'mailto:a@x';
        $message->message = self::calendar($events);
        $sequence = $message->message->VEVENT->SEQUENCE;
        $message->sequence = $sequence ? (int) $sequence->getValue() : null;

        return $message;
    }

    public static function olderMessages(): \Generator
    {
        $t1 = '20260101T000001Z';
        $t2 = '20260101T000002Z';
        $t3 = '20260101T000003Z';
        foreach (['REQUEST', 'CANCEL'] as $method) {
            yield "$method, lower SEQUENCE" => [$method, self::event(self::MASTER, 2, $t2, 'new'), self::event(self::MASTER, 1, $t1, 'old')];
            yield "$method, lower SEQUENCE, no DTSTAMP" => [$method, self::event(self::MASTER, 2, null, 'new'), self::event(self::MASTER, 1, null, 'old')];
            yield "$method, no SEQUENCE" => [$method, self::event(self::MASTER, 2, $t2, 'new'), self::event(self::MASTER, null, $t1, 'old')];
            yield "$method, lower SEQUENCE, DTSTAMP not in UTC" => [$method, self::event(self::MASTER, 2, $t2, 'new'), self::event(self::MASTER, 1, '20270101T000000', 'old')];
            yield "$method, same SEQUENCE, older DTSTAMP" => [$method, self::event(self::MASTER, 2, $t2, 'new'), self::event(self::MASTER, 2, $t1, 'old')];
            yield "$method, same override" => [
                $method,
                self::event(self::MASTER, 0, $t1, 'master').self::event(self::OVERRIDE, 2, $t3, 'new'),
                self::event(self::OVERRIDE, 1, $t2, 'old'),
            ];
            yield "$method, override older than the master" => [$method, self::event(self::MASTER, 2, $t2, 'new'), self::event(self::OVERRIDE, 1, $t1, 'old')];
            yield "$method, master older than an override" => [
                $method,
                self::event(self::MASTER, 0, $t1, 'master').self::event(self::OVERRIDE, 1, $t2, 'new'),
                self::event(self::MASTER, 0, $t1, 'master'),
            ];
        }
    }

    #[DataProvider('olderMessages')]
    public function testAnOlderMessageIsRefused(string $method, string $stored, string $received): void
    {
        $stored = self::calendar($stored);
        $before = $stored->serialize();
        try {
            (new Broker())->processMessage(self::message($method, $received), $stored);
            self::fail('The older message was applied.');
        } catch (ITipException $e) {
            self::assertSame("The $method is older than the stored event.", $e->getMessage());
        }
        self::assertSame($before, $stored->serialize());
    }

    public static function appliedMessages(): \Generator
    {
        $t1 = '20260101T000001Z';
        $t2 = '20260101T000002Z';
        $t3 = '20260101T000003Z';
        yield 'higher SEQUENCE, older DTSTAMP' => [self::event(self::MASTER, 1, $t2, 'old'), self::event(self::MASTER, 2, $t1, 'new')];
        yield 'same SEQUENCE and DTSTAMP' => [self::event(self::MASTER, 1, $t1, 'old'), self::event(self::MASTER, 1, $t1, 'new')];
        yield 'same SEQUENCE, no DTSTAMP' => [self::event(self::MASTER, 1, $t1, 'old'), self::event(self::MASTER, 1, null, 'new')];
        // The attendee's client raised it, or the organizer's lowered it.
        yield 'lower SEQUENCE, later DTSTAMP' => [self::event(self::MASTER, 5, $t1, 'old'), self::event(self::MASTER, 1, $t2, 'new')];
        yield 'new override with a lower SEQUENCE' => [self::event(self::MASTER, 5, $t1, 'old'), self::event(self::OVERRIDE, 0, $t1, 'new')];
        yield 'message as recent as its last event' => [
            self::event(self::MASTER, 1, $t1, 'master').self::event(self::OVERRIDE, 1, $t2, 'old'),
            self::event(self::MASTER, 1, $t1, 'master').self::event(self::OVERRIDE, 1, $t3, 'new'),
        ];
        yield 'override not concerned by the message' => [
            self::event(self::MASTER, 1, $t1, 'master').self::event(self::OVERRIDE, 1, $t3, 'other'),
            self::event('RECURRENCE-ID:20260104T100000Z', 1, $t2, 'new'),
        ];
        yield 'cancelled event invited again' => [
            self::event(self::MASTER, 0, $t1, 'old', "STATUS:CANCELLED\r\n"),
            self::event(self::MASTER, 0, $t2, 'new'),
        ];
    }

    #[DataProvider('appliedMessages')]
    public function testAMessageThatIsNotOlderIsApplied(string $stored, string $received): void
    {
        $stored = self::calendar($stored);
        (new Broker())->processMessage(self::message('REQUEST', $received), $stored);

        self::assertStringContainsString("SUMMARY:new\r\n", $stored->serialize());
        self::assertStringNotContainsString("STATUS:CANCELLED\r\n", $stored->serialize());
    }

    public function testACancelDoesNotLowerTheSequence(): void
    {
        $stored = self::calendar(self::event(self::MASTER, 5, '20260101T000001Z', 'x'));
        (new Broker())->processMessage(self::message('CANCEL', self::event(self::MASTER, 1, '20260101T000002Z', 'x')), $stored);

        self::assertSame('CANCELLED', (string) $stored->VEVENT->STATUS);
        self::assertSame(5, $stored->VEVENT->SEQUENCE->getValue());
    }

    public function testACancelKeepsThePlaceOfTheDtStamp(): void
    {
        $stored = self::calendar(self::event(self::MASTER, 0, '20260101T000001Z', 'x', "LOCATION:y\r\n"));
        (new Broker())->processMessage(self::message('CANCEL', self::event(self::MASTER, 1, '20260101T000002Z', 'x')), $stored);

        self::assertStringContainsString("DTSTAMP:20260101T000002Z\r\nLOCATION:y\r\n", $stored->serialize());
    }

    public static function messagesBeforeACancel(): array
    {
        $master = self::event(self::MASTER, 0, '20260101T000001Z', 'x');
        $override = self::event(self::OVERRIDE, 1, '20260101T000002Z', 'x');

        return [
            'cancelled event, its REQUEST' => [[$master], self::MASTER, $master],
            'cancelled event, an update that had not arrived' => [[$master], self::MASTER, self::event(self::MASTER, 1, '20260101T000002Z', 'x')],
            'cancelled instance, the REQUEST of the series' => [[$master], self::OVERRIDE, $master],
            'cancelled override, its REQUEST' => [[$master, $override], self::OVERRIDE, $override],
        ];
    }

    /**
     * What was cancelled does not come back with a REQUEST sent before.
     */
    #[DataProvider('messagesBeforeACancel')]
    public function testARequestSentBeforeTheCancelIsRefused(array $requests, string $cancelled, string $sentAgain): void
    {
        $stored = null;
        foreach ($requests as $request) {
            $stored = (new Broker())->processMessage(self::message('REQUEST', $request), $stored);
        }
        $cancel = self::message('CANCEL', self::event($cancelled, 1, '20260101T000003Z', 'x'));
        $stored = (new Broker())->processMessage($cancel, $stored);
        self::assertCount(1, $stored->select('VEVENT'));
        self::assertSame('20260101T000003Z', (string) $stored->VEVENT->DTSTAMP);
        $before = $stored->serialize();

        try {
            (new Broker())->processMessage(self::message('REQUEST', $sentAgain), $stored);
            self::fail('What was cancelled came back.');
        } catch (ITipException) {
        }
        self::assertSame($before, $stored->serialize());
    }

    public static function invalidDtStamps(): array
    {
        return [
            'no such day' => ['20260132T000000Z'],
            'no such month' => ['20261301T000000Z'],
            'no such hour' => ['20260102T250000Z'],
            'not in UTC' => ['20260102T000000'],
        ];
    }

    /**
     * The date of a CANCEL is only recorded when it is one.
     */
    #[DataProvider('invalidDtStamps')]
    public function testAnInvalidDtStampOfACancelIsNotRecorded(string $dtStamp): void
    {
        foreach ([self::MASTER, self::OVERRIDE] as $cancelled) {
            $stored = self::calendar(self::event(self::MASTER, 0, '20260101T000001Z', 'x'));
            (new Broker())->processMessage(self::message('CANCEL', self::event($cancelled, 1, $dtStamp, 'x')), $stored);

            self::assertSame(1, $stored->VEVENT->SEQUENCE->getValue());
            self::assertSame('20260101T000001Z', (string) $stored->VEVENT->DTSTAMP);
        }
    }

    public static function unusableDtStamps(): array
    {
        return self::invalidDtStamps() + [
            'none' => [null],
            'last one' => ['99991231T235959Z'],
            'in two days' => [gmdate('Ymd\THis\Z', time() + 2 * 86400)],
        ];
    }

    /**
     * A forged invitation cannot refuse the messages of the organizer that
     * come after it, whatever its DTSTAMP and SEQUENCE.
     */
    #[DataProvider('unusableDtStamps')]
    public function testAnInvitationWithoutAUsableDtStampIsReplaced(?string $dtStamp): void
    {
        foreach (['REQUEST', 'CANCEL'] as $method) {
            $before = gmdate('Ymd\THis\Z');
            $stored = (new Broker())->processMessage(self::message('REQUEST', self::event(self::MASTER, PHP_INT_MAX, $dtStamp, 'forged')));
            if (null !== $dtStamp) {
                self::assertGreaterThanOrEqual($before, (string) $stored->VEVENT->DTSTAMP);
                self::assertLessThanOrEqual(gmdate('Ymd\THis\Z'), (string) $stored->VEVENT->DTSTAMP);
            }

            $later = self::event(self::MASTER, 0, gmdate('Ymd\THis\Z', time() + 5), 'new');
            $stored = (new Broker())->processMessage(self::message($method, $later), $stored);
            self::assertSame('CANCEL' === $method ? 'CANCELLED' : '', (string) $stored->VEVENT->STATUS);
            self::assertSame('CANCEL' === $method ? 'forged' : 'new', (string) $stored->VEVENT->SUMMARY);
        }
    }

    /**
     * The same for an event stored before its DTSTAMP was checked.
     */
    #[DataProvider('unusableDtStamps')]
    public function testAStoredEventWithoutAUsableDtStampIsReplaced(?string $dtStamp): void
    {
        foreach (['REQUEST', 'CANCEL'] as $method) {
            $stored = self::calendar(self::event(self::MASTER, PHP_INT_MAX, $dtStamp, 'forged'));
            $sent = gmdate('Ymd\THis\Z');
            $stored = (new Broker())->processMessage(self::message($method, self::event(self::MASTER, 0, $sent, 'new')), $stored);

            self::assertSame('CANCEL' === $method ? 'CANCELLED' : '', (string) $stored->VEVENT->STATUS);
            self::assertSame($sent, (string) $stored->VEVENT->DTSTAMP);
        }
    }

    public function testAnUpdateDoesNotStoreADtStampInTheFuture(): void
    {
        $stored = self::calendar(self::event(self::MASTER, 0, '20260101T000001Z', 'old'));
        $update = self::event(self::MASTER, 1, '99991231T235959Z', 'new').self::event(self::OVERRIDE, 1, '99991231T235959Z', 'new');
        $stored = (new Broker())->processMessage(self::message('REQUEST', $update), $stored);

        self::assertCount(2, $stored->select('VEVENT'));
        foreach ($stored->select('VEVENT') as $vevent) {
            self::assertLessThanOrEqual(gmdate('Ymd\THis\Z'), (string) $vevent->DTSTAMP);
        }
    }

    /**
     * Its other events keep the date they had.
     */
    public function testAnUpdateOfAnInstanceDoesNotDateTheMaster(): void
    {
        $stored = self::calendar(self::event(self::MASTER, 0, '20260102T000000', 'old'));
        $update = self::event(self::OVERRIDE, 1, '99991231T235959Z', 'new');
        $stored = (new Broker())->processMessage(self::message('REQUEST', $update), $stored);

        self::assertStringContainsString("DTSTAMP:20260102T000000\r\n", $stored->serialize());
        self::assertStringNotContainsString('99991231', $stored->serialize());
    }

    /**
     * The clock of an organizer may be days ahead: the message counts as sent
     * now, whatever the date of its other events.
     */
    public function testAMessageInTheFutureIsNotOlder(): void
    {
        $events = static fn (string $dtStamp, int $sequence, string $summary) => self::event(self::MASTER, $sequence, $dtStamp, $summary)
            .self::event(self::OVERRIDE, $sequence, '20260101T000001Z', 'x');
        $future = gmdate('Ymd\THis\Z', time() + 2 * 86400);
        foreach (['REQUEST', 'CANCEL'] as $method) {
            $stored = self::calendar($events('20260101T000002Z', 5, 'old'));
            $before = gmdate('Ymd\THis\Z');
            $stored = (new Broker())->processMessage(self::message($method, $events($future, 1, 'new')), $stored);

            self::assertSame('CANCEL' === $method ? 'CANCELLED' : '', (string) $stored->VEVENT->STATUS);
            self::assertGreaterThanOrEqual($before, (string) $stored->VEVENT->DTSTAMP);
            self::assertLessThanOrEqual(gmdate('Ymd\THis\Z'), (string) $stored->VEVENT->DTSTAMP);
        }
    }

    /**
     * The clock of the organizer may be ahead.
     */
    public function testADtStampSlightlyInTheFutureIsKept(): void
    {
        $sent = gmdate('Ymd\THis\Z', time() + 3600);
        $stored = (new Broker())->processMessage(self::message('REQUEST', self::event(self::MASTER, 0, $sent, 'new')));

        self::assertSame($sent, (string) $stored->VEVENT->DTSTAMP);
    }

    /**
     * An event without SEQUENCE has the default one, 0, and not the one of
     * another event of the message, which Message::$sequence holds.
     *
     * @param string[] $received
     */
    #[DataProvider('messagesWithOneSequence')]
    public function testAnEventWithoutSequenceDoesNotTakeTheSequenceOfAnother(string $method, string $stored, array $received): void
    {
        $storedCalendar = self::calendar($stored);
        $before = $storedCalendar->serialize();
        $message = self::message($method, implode('', $received));
        self::assertSame(3, $message->sequence);

        try {
            (new Broker())->processMessage($message, $storedCalendar);
            self::fail('The older '.$method.' was applied.');
        } catch (ITipException $e) {
            self::assertSame('The '.$method.' is older than the stored event.', $e->getMessage());
        }

        self::assertSame($before, $storedCalendar->serialize());
    }

    public static function messagesWithOneSequence(): \Generator
    {
        $t1 = '20260101T000001Z';
        $t2 = '20260101T000002Z';
        foreach (['REQUEST', 'CANCEL'] as $method) {
            yield "$method, the master has none" => [
                $method,
                self::event(self::MASTER, 2, $t2, 'new'),
                [self::event(self::OVERRIDE, 3, $t1, 'override'), self::event(self::MASTER, null, $t1, 'old')],
            ];
            yield "$method, the override has none" => [
                $method,
                self::event(self::MASTER, 2, $t1, 'master').self::event(self::OVERRIDE, 0, $t2, 'new'),
                [self::event(self::MASTER, 3, $t1, 'master'), self::event(self::OVERRIDE, null, $t1, 'old')],
            ];
        }
    }

    /**
     * The SEQUENCE of the message is the one of the transport, or of another
     * event.
     */
    public function testACancelWithoutSequenceIsAppliedAgainWhenItIsReceivedTwice(): void
    {
        foreach ([self::MASTER, self::OVERRIDE] as $cancelled) {
            $stored = self::calendar(self::event(self::MASTER, null, '20260101T000000Z', 'Stored').self::event(self::OVERRIDE, null, '20260101T000000Z', 'Stored'));
            $message = self::message('CANCEL', self::event($cancelled, null, '20260102T000000Z', 'Cancelled'));
            $message->sequence = 5;

            $once = (new Broker())->processMessage($message, $stored)->serialize();
            self::assertStringContainsString('SEQUENCE:0', $once);
            self::assertStringNotContainsString('SEQUENCE:5', $once);
            self::assertSame($once, (new Broker())->processMessage($message, Reader::read($once))->serialize());
        }
    }
}
