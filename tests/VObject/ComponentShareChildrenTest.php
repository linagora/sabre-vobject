<?php

namespace Sabre\VObject;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sabre\VObject\Component\VEvent;

/**
 * Component::shareChildren(): a component and its copies behave as if each
 * had its own children.
 */
class ComponentShareChildrenTest extends TestCase
{
    private const EVENT = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:x\r\nBEGIN:VEVENT\r\nUID:x\r\nDTSTAMP:20260101T000000Z\r\n"
        ."DTSTART;TZID=Europe/Paris:20260101T100000\r\nSUMMARY:one\r\n123:number\r\nWORK.X-NOTE:grouped\r\n"
        ."ATTENDEE;CN=A;PARTSTAT=ACCEPTED:mailto:a@example.org\r\nATTENDEE:mailto:b@example.org\r\n"
        ."BEGIN:VALARM\r\nACTION:EMAIL\r\nATTENDEE:mailto:a@example.org\r\nEND:VALARM\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";

    private static function event(): VEvent
    {
        $calendar = Reader::read(self::EVENT);

        return $calendar->VEVENT;
    }

    /**
     * @return iterable<string, array{\Closure(Component): mixed}>
     */
    public static function changes(): iterable
    {
        yield 'a property read by name' => [static function (Component $event): void { $event->SUMMARY->setValue('two'); }];
        yield 'a property selected' => [static function (Component $event): void { $event->select('SUMMARY')[0]->setValue('two'); }];
        yield 'a property selected by its group' => [static function (Component $event): void { $event->select('WORK.')[0]->setValue('two'); }];
        yield 'a parameter' => [static function (Component $event): void { $event->ATTENDEE['PARTSTAT']->setValue('DECLINED'); }];
        yield 'the second property of a name' => [static function (Component $event): void { $event->ATTENDEE[1]['PARTSTAT'] = 'DECLINED'; }];
        yield 'all the children' => [static function (Component $event): void {
            foreach ($event->children() as $child) {
                if ($child instanceof Property) {
                    $child['X-PARAM'] = 'two';
                }
            }
        }];
        yield 'a component' => [static function (Component $event): void { $event->getComponents()[0]->add('TRIGGER', '-PT5M'); }];
        yield 'a property of a component' => [static function (Component $event): void { $event->VALARM->ATTENDEE->setValue('mailto:b@example.org'); }];
        yield 'a property added to others' => [static function (Component $event): void { $event->add('ATTENDEE', 'mailto:c@example.org'); }];
        yield 'a property set' => [static function (Component $event): void { $event->SUMMARY = 'two'; }];
        yield 'a property unset' => [static function (Component $event): void { unset($event->ATTENDEE); }];
        yield 'a property removed' => [static function (Component $event): void { $event->remove($event->select('ATTENDEE')[0]); }];
        yield 'several properties removed' => [static function (Component $event): void { $event->removeChildren($event->select('ATTENDEE')); }];
        yield 'validate' => [static function (Component $event): void { $event->validate(Node::REPAIR); }];
        yield 'destroy' => [static function (Component $event): void { $event->destroy(); }];
    }

    /**
     * @param \Closure(Component): mixed $change
     */
    #[DataProvider('changes')]
    public function testAChangeIsTheSameAsWithoutSharingAndLeavesTheOthersUnchanged(\Closure $change): void
    {
        $expected = self::event();
        $change($expected);

        $source = self::event();
        $before = $source->serialize();
        $source->shareChildren();
        $first = clone $source;
        $second = clone $source;
        $copyOfFirst = clone $first;

        $change($first);

        self::assertSame($expected->serialize(), $first->serialize());
        foreach ([$source, $second, $copyOfFirst] as $other) {
            self::assertSame($before, $other->serialize());
        }

        $change($source);

        self::assertSame($expected->serialize(), $source->serialize());
        self::assertSame($before, $second->serialize());
        self::assertSame($before, $copyOfFirst->serialize());
    }

    public function testTheNodesOfACopyBelongToIt(): void
    {
        $source = self::event();
        $source->shareChildren();
        $calendar = new Component\VCalendar();
        $copy = clone $source;
        $calendar->add($copy);

        self::assertSame($copy->SUMMARY, $copy->SUMMARY);
        self::assertNotSame($source->SUMMARY, $copy->SUMMARY);
        self::assertSame(array_keys($source->select('ATTENDEE')), array_keys($copy->select('ATTENDEE')));
        foreach ($copy->children() as $child) {
            self::assertSame($copy, $child->parent);
            if ($child instanceof Property) {
                self::assertSame($calendar, $child->root);
                foreach ($child->parameters() as $parameter) {
                    self::assertSame($child, $parameter->parent);
                }
            }
        }
        self::assertSame($copy->VALARM, $copy->VALARM->ACTION->parent);
        self::assertSame($calendar, $copy->VALARM->ACTION->root);
    }

    public function testIterationGoesOverTheNodesOfTheCopy(): void
    {
        $source = self::event();
        // Sets the iterator of the first ATTENDEE.
        self::assertCount(2, $source->ATTENDEE);
        $source->shareChildren();
        $copy = clone $source;

        $attendees = $copy->select('ATTENDEE');
        self::assertSame($attendees, iterator_to_array($attendees[0]));
        self::assertTrue(isset($copy->ATTENDEE));
        self::assertFalse(isset($copy->LOCATION));
    }

    public function testACopyIsWrittenAsItsSource(): void
    {
        $expected = self::event();
        $source = self::event();
        $source->shareChildren();

        self::assertSame($expected->serialize(), (clone $source)->serialize());
        self::assertSame(json_encode($expected), json_encode(clone $source));

        // An element name cannot be a number.
        unset($expected->{'123'}, $source->{'123'});
        $writeXml = static function (VEvent $event): string {
            $calendar = new Component\VCalendar([], false);
            $calendar->add($event);

            return Writer::writeXml($calendar);
        };
        self::assertSame($writeXml($expected), $writeXml(clone $source));
    }

    /**
     * Such a class may read $children itself, or override children().
     */
    public function testAClassOfAnApplicationIsCopiedInFull(): void
    {
        $event = new class(new Component\VCalendar(), 'VEVENT', ['SUMMARY' => 'one', 'X-PRIVATE' => 'one'], false) extends VEvent {
            public function children(): array
            {
                return array_values(array_filter(
                    parent::children(),
                    static fn (Node $child): bool => 'X-PRIVATE' !== $child->name
                ));
            }

            public function rename(string $summary): void
            {
                foreach ($this->children['SUMMARY'] as $property) {
                    $property->setValue($summary);
                }
            }
        };
        $event->shareChildren();
        $copy = clone $event;
        $copy->rename('two');

        self::assertSame("BEGIN:VEVENT\r\nSUMMARY:one\r\nEND:VEVENT\r\n", $event->serialize());
        self::assertSame("BEGIN:VEVENT\r\nSUMMARY:two\r\nEND:VEVENT\r\n", $copy->serialize());
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function namesWithAGroup(): array
    {
        return [
            'a name that has a dot after its group' => ['X-A.EMAIL', false],
            'its group and name' => ['item1.X-A.EMAIL', true],
            'a group and a name, next to a property named the same' => ['G.X-B', true],
            'another group' => ['H.X-B', false],
            'without a group' => ['.UID', true],
            'without a group, for a property that has one' => ['.X-B', false],
            'a group only' => ['G.', true],
            'an empty name' => ['', false],
        ];
    }

    #[DataProvider('namesWithAGroup')]
    public function testIssetReadsTheGroupOfASharedProperty(string $name, bool $expected): void
    {
        $event = Reader::read(
            "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nBEGIN:VEVENT\r\nUID:x\r\nitem1.X-A.EMAIL:c@example.com\r\n"
            ."G.X-B:1\r\nG.G.X-B:2\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n"
        )->VEVENT;
        self::assertInstanceOf(Component::class, $event);
        $event->add('EMPTY.', 'a property without a name');
        self::assertSame($expected, $event->__isset($name));

        $event->shareChildren();
        $copy = clone $event;

        self::assertSame($expected, $event->__isset($name));
        self::assertSame($expected, $copy->__isset($name));
        self::assertSame($expected, [] !== $copy->select($name));
    }
}
