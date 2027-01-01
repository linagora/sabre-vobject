<?php

namespace Sabre\VObject\ITip;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\Reader;

/**
 * A REPLY of an attendee that is older than their last one, or than the event,
 * delivered late or sent again by someone who holds it.
 */
class BrokerProcessOlderReplyTest extends TestCase
{
    private const T1 = '20260101T000001Z';
    private const T2 = '20260101T000002Z';
    private const T3 = '20260101T000003Z';
    private const FIRST = 'RECURRENCE-ID:20260103T100000Z';
    private const SECOND = 'RECURRENCE-ID:20260104T100000Z';

    private static function calendar(string $events): VCalendar
    {
        $calendar = Reader::read("BEGIN:VCALENDAR\r\nVERSION:2.0\r\n{$events}END:VCALENDAR\r\n");
        self::assertInstanceOf(VCalendar::class, $calendar);

        return $calendar;
    }

    private static function stored(int $sequence = 0, ?string $dtStamp = self::T1): VCalendar
    {
        return self::calendar("BEGIN:VEVENT\r\nUID:x\r\nDTSTART:20260101T100000Z\r\nRRULE:FREQ=DAILY;COUNT=9\r\n"
            .(null === $dtStamp ? '' : "DTSTAMP:$dtStamp\r\n")
            ."SEQUENCE:$sequence\r\nORGANIZER:mailto:o@x\r\nATTENDEE:mailto:a@x\r\nATTENDEE:mailto:b@x\r\nEND:VEVENT\r\n");
    }

    private static function replyEvent(string $partstat, ?string $dtStamp, ?int $sequence = 0, string $recurrenceId = '', string $sender = 'a'): string
    {
        return "BEGIN:VEVENT\r\nUID:x\r\nDTSTART:20260101T100000Z\r\n"
            .('' === $recurrenceId ? '' : "$recurrenceId\r\n")
            .(null === $dtStamp ? '' : "DTSTAMP:$dtStamp\r\n")
            .(null === $sequence ? '' : "SEQUENCE:$sequence\r\n")
            ."ORGANIZER:mailto:o@x\r\nATTENDEE;PARTSTAT=$partstat:mailto:$sender@x\r\nEND:VEVENT\r\n";
    }

    private static function reply(VCalendar $stored, string $events, string $sender = 'a'): void
    {
        $message = new Message();
        $message->method = 'REPLY';
        $message->component = 'VEVENT';
        $message->uid = 'x';
        $message->sender = "mailto:$sender@x";
        $message->recipient = 'mailto:o@x';
        $message->message = self::calendar($events);
        (new Broker())->processMessage($message, $stored);
    }

    private static function assertReplyRefused(VCalendar $stored, string $events): void
    {
        $before = $stored->serialize();
        try {
            self::reply($stored, $events);
            self::fail('The older REPLY was applied.');
        } catch (ITipException $e) {
            self::assertSame('The REPLY is older than the stored event.', $e->getMessage());
        }
        self::assertSame($before, $stored->serialize());
    }

    /**
     * The PARTSTAT of an attendee, by event.
     *
     * @return string[]
     */
    private static function partStats(VCalendar $stored, int $attendee = 0): array
    {
        return array_map(
            static fn ($event) => (string) $event->select('ATTENDEE')[$attendee]['PARTSTAT'],
            array_values($stored->select('VEVENT'))
        );
    }

    public static function instances(): array
    {
        return ['master' => [''], 'instance' => [self::FIRST]];
    }

    #[DataProvider('instances')]
    public function testAnEarlierReplyIsRefused(string $recurrenceId): void
    {
        $stored = self::stored();
        $accepted = self::replyEvent('ACCEPTED', self::T2, 0, $recurrenceId);
        self::reply($stored, $accepted);
        self::reply($stored, self::replyEvent('DECLINED', self::T3, 0, $recurrenceId));

        self::assertReplyRefused($stored, $accepted);
        // Whatever its SEQUENCE: it is the one of the attendee's copy.
        self::assertReplyRefused($stored, self::replyEvent('ACCEPTED', self::T2, 5, $recurrenceId));
        $partStats = self::partStats($stored);
        self::assertSame('DECLINED', end($partStats));
    }

    public function testAReplyToAnEarlierRevisionIsRefused(): void
    {
        self::assertReplyRefused(self::stored(2, self::T3), self::replyEvent('ACCEPTED', self::T2, 0));
        self::assertReplyRefused(self::stored(2, self::T3), self::replyEvent('ACCEPTED', self::T2, 0, self::FIRST));
    }

    /**
     * The client of the organizer kept the DTSTAMP of the event.
     */
    public function testAnAppliedReplyIsNotAppliedToALaterRevision(): void
    {
        $stored = self::stored();
        $accepted = self::replyEvent('ACCEPTED', self::T2);
        self::reply($stored, $accepted);
        $stored->VEVENT->SEQUENCE = 1;
        $stored->VEVENT->ATTENDEE['PARTSTAT'] = 'NEEDS-ACTION';

        self::assertReplyRefused($stored, $accepted);
    }

    public static function appliedReplies(): array
    {
        return [
            'lower SEQUENCE, later DTSTAMP' => [self::stored(2, self::T1), self::replyEvent('ACCEPTED', self::T2, 0)],
            'no SEQUENCE, later DTSTAMP' => [self::stored(2, self::T1), self::replyEvent('ACCEPTED', self::T2, null)],
            'same SEQUENCE, older than the event' => [self::stored(2, self::T3), self::replyEvent('ACCEPTED', self::T2, 2)],
            'no SEQUENCE, older than the event' => [self::stored(2, self::T3), self::replyEvent('ACCEPTED', self::T2, null)],
            'no DTSTAMP' => [self::stored(2, self::T3), self::replyEvent('ACCEPTED', null, 0)],
            'event without DTSTAMP' => [self::stored(2, null), self::replyEvent('ACCEPTED', self::T2, 0)],
        ];
    }

    #[DataProvider('appliedReplies')]
    public function testAReplyThatIsNotOlderIsApplied(VCalendar $stored, string $reply): void
    {
        self::reply($stored, $reply);
        self::assertSame(['ACCEPTED'], self::partStats($stored));
    }

    public function testAReplyDeliveredTwiceIsApplied(): void
    {
        $stored = self::stored();
        $reply = self::replyEvent('ACCEPTED', self::T2);
        self::reply($stored, $reply);
        $before = $stored->serialize();
        self::reply($stored, $reply);

        self::assertSame($before, $stored->serialize());
    }

    /**
     * The clock of the second client is behind the one of the first.
     */
    public function testAnAnswerToALaterRevisionIsApplied(): void
    {
        $stored = self::stored();
        self::reply($stored, self::replyEvent('ACCEPTED', self::T3, 0));
        $stored->VEVENT->SEQUENCE = 1;
        self::reply($stored, self::replyEvent('DECLINED', self::T2, 1));

        self::assertSame(['DECLINED'], self::partStats($stored));
        self::assertReplyRefused($stored, self::replyEvent('ACCEPTED', self::T3, 0));
    }

    /**
     * The client of the organizer changed the event, not its SEQUENCE.
     */
    public function testAnAppliedReplyIsNotAppliedAfterAChangeOfTheEvent(): void
    {
        $stored = self::stored();
        $accepted = self::replyEvent('ACCEPTED', self::T2);
        self::reply($stored, $accepted);
        $stored->VEVENT->DTSTAMP = self::T3;
        $stored->VEVENT->ATTENDEE['PARTSTAT'] = 'NEEDS-ACTION';

        self::assertReplyRefused($stored, $accepted);
    }

    public function testAnEarlierReplyIsRefusedAfterOneWithoutDtStamp(): void
    {
        foreach ([null, '20260101T000005'] as $dtStamp) {
            $stored = self::stored();
            $accepted = self::replyEvent('ACCEPTED', self::T2);
            self::reply($stored, $accepted);
            self::reply($stored, self::replyEvent('DECLINED', $dtStamp));

            self::assertReplyRefused($stored, $accepted);
        }
    }

    /**
     * The client of the organizer copied the ATTENDEEs of the master.
     */
    public function testReplyToAnOverrideCopiedFromTheMaster(): void
    {
        $stored = self::stored();
        self::reply($stored, self::replyEvent('ACCEPTED', self::T3));
        $override = clone $stored->VEVENT;
        unset($override->RRULE);
        $override->add('RECURRENCE-ID', '20260103T100000Z');
        $stored->add($override);
        self::reply($stored, self::replyEvent('DECLINED', self::T2, 0, self::FIRST));

        self::assertSame(['ACCEPTED', 'DECLINED'], self::partStats($stored));
    }

    /**
     * The answers to a series and to its instances may arrive in any order.
     */
    public function testReplyToAnInstanceAfterALaterOneToTheSeries(): void
    {
        $stored = self::stored();
        self::reply($stored, self::replyEvent('ACCEPTED', self::T3));
        self::reply($stored, self::replyEvent('ACCEPTED', self::T3, 0, '', 'b'), 'b');
        self::reply($stored, self::replyEvent('DECLINED', self::T2, 0, self::FIRST));
        self::reply($stored, self::replyEvent('TENTATIVE', self::T2, 0, self::FIRST, 'b'), 'b');

        self::assertSame(['ACCEPTED', 'DECLINED'], self::partStats($stored));
        self::assertSame(['ACCEPTED', 'TENTATIVE'], self::partStats($stored, 1));
    }

    public function testOnlyTheOlderAnswersOfAReplyAreLeftOut(): void
    {
        $stored = self::stored();
        self::reply($stored, self::replyEvent('DECLINED', self::T3, 0, self::FIRST));
        self::reply($stored, self::replyEvent('ACCEPTED', self::T2, 0, self::FIRST).self::replyEvent('ACCEPTED', self::T2, 0, self::SECOND));

        self::assertSame(['', 'DECLINED', 'ACCEPTED'], self::partStats($stored));
    }

    /**
     * A client whose clock is ahead does not refuse the next answers.
     */
    public function testAReplyInTheFutureDoesNotRefuseTheNextOnes(): void
    {
        foreach (['+7 hours', '+2 years'] as $ahead) {
            $stored = self::stored();
            self::reply($stored, self::replyEvent('ACCEPTED', gmdate('Ymd\THis\Z', strtotime($ahead))));
            self::reply($stored, self::replyEvent('DECLINED', gmdate('Ymd\THis\Z', time() + 5)));

            self::assertSame(['DECLINED'], self::partStats($stored));
        }
    }

    public function testAnUnusableStoredDateIsIgnored(): void
    {
        foreach (['x', '20260101T000003Z', '99991231T235959Z/0/master', '20261301T000000Z/0/master'] as $date) {
            $stored = self::stored();
            $stored->VEVENT->ATTENDEE['X-LAST-REPLY'] = $date;
            self::reply($stored, self::replyEvent('ACCEPTED', self::T2));

            self::assertSame(['ACCEPTED'], self::partStats($stored));
            self::assertSame(self::T2.'/0/master', (string) $stored->VEVENT->ATTENDEE['X-LAST-REPLY']);
        }
    }

    /**
     * With one attendee, and with those that share the events of the messages.
     */
    #[DataProvider('attendeeCounts')]
    public function testTheDateOfAReplyIsNotSent(int $others): void
    {
        $stored = self::stored();
        self::reply($stored, self::replyEvent('ACCEPTED', self::T2));
        self::reply($stored, self::replyEvent('DECLINED', self::T2, 0, self::FIRST));
        self::assertSame(2, substr_count($stored->serialize(), 'X-LAST-REPLY='));
        foreach ($stored->select('VEVENT') as $event) {
            for ($i = 0; $i < $others; ++$i) {
                $event->add('ATTENDEE', "mailto:c$i@x");
            }
        }
        $before = $stored->serialize();

        $messages = (new Broker())->parseEvent($stored, 'mailto:o@x');
        self::assertCount(2 + $others, $messages);
        foreach ($messages as $message) {
            self::assertCount(2, $message->message->select('VEVENT'));
            self::assertStringNotContainsString('X-LAST-REPLY', $message->message->serialize());
        }
        self::assertSame($before, $stored->serialize());
    }

    public static function attendeeCounts(): array
    {
        return ['few' => [0], 'many' => [3]];
    }

    /**
     * A REPLY made by the broker, applied without having been serialized.
     */
    public function testAReplyOfTheBrokerIsAppliedAsIs(): void
    {
        // Later than the REPLY: only its SEQUENCE tells it is not older.
        $stored = self::stored(3, gmdate('Ymd\THis\Z', time() + 3600));
        $request = (new Broker())->parseEvent($stored, 'mailto:o@x')[0];
        $copy = (new Broker())->processMessage($request);
        self::assertInstanceOf(VCalendar::class, $copy);
        $accepted = clone $copy;
        $accepted->VEVENT->ATTENDEE['PARTSTAT'] = 'ACCEPTED';

        $replies = (new Broker())->parseEvent($accepted, 'mailto:a@x', $copy);
        self::assertCount(1, $replies);
        self::assertSame('REPLY', $replies[0]->method);
        self::assertSame(3, $replies[0]->message->VEVENT->SEQUENCE->getValue());
        (new Broker())->processMessage($replies[0], $stored);

        self::assertSame(['ACCEPTED'], self::partStats($stored));
        self::assertStringEndsWith('/3/master', (string) $stored->VEVENT->ATTENDEE['X-LAST-REPLY']);
    }
}
