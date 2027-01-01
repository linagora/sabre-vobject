<?php

namespace Sabre\VObject;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\Component\VCard;

class ComponentTest extends TestCase
{
    public function testIterate(): void
    {
        $comp = new VCalendar([], false);

        $sub = $comp->createComponent('VEVENT');
        $comp->add($sub);

        $sub = $comp->createComponent('VTODO');
        $comp->add($sub);

        $count = 0;
        foreach ($comp->children() as $key => $subcomponent) {
            ++$count;
            self::assertInstanceOf(Component::class, $subcomponent);

            if (2 === $count) {
                self::assertEquals(1, $key);
            }
        }
        self::assertEquals(2, $count);
    }

    public function testMagicGet(): void
    {
        $comp = new VCalendar([], false);

        $sub = $comp->createComponent('VEVENT');
        $comp->add($sub);

        $sub = $comp->createComponent('VTODO');
        $comp->add($sub);

        $event = $comp->VEVENT;
        self::assertInstanceOf(Component::class, $event);
        self::assertEquals('VEVENT', $event->name);

        self::assertNull($comp->VJOURNAL);
    }

    /**
     * @throws InvalidDataException
     */
    public function testMagicGetGroups(): void
    {
        $comp = new VCard();

        $sub = $comp->createProperty('GROUP1.EMAIL', '1@1.com');
        $comp->add($sub);

        $sub = $comp->createProperty('GROUP2.EMAIL', '2@2.com');
        $comp->add($sub);

        $sub = $comp->createProperty('EMAIL', '3@3.com');
        $comp->add($sub);

        $sub = $comp->createProperty('0.EMAIL', '0@0.com');
        $comp->add($sub);

        $emails = $comp->EMAIL;
        self::assertCount(4, $emails);

        $email1 = $comp->{'group1.email'};
        self::assertEquals('EMAIL', $email1[0]->name);
        self::assertEquals('GROUP1', $email1[0]->group);

        $email0 = $comp->{'0.email'};
        self::assertEquals('EMAIL', $email0[0]->name);
        self::assertEquals('0', $email0[0]->group);

        // this is supposed to return all EMAIL properties that do not have a group
        $email3 = $comp->{'.email'};
        self::assertEquals('EMAIL', $email3[0]->name);
        self::assertEquals(null, $email3[0]->group);

        // this is supposed to return all properties that do not have a group
        $nogroupProps = $comp->{'.'};
        self::assertGreaterThan(0, count($email3));
        foreach ($nogroupProps as $prop) {
            self::assertEquals(null, $prop->group);
        }
    }

    public function testAddGroupProperties(): void
    {
        $comp = new VCard([
            'VERSION' => '3.0',
            'item2.X-ABLabel' => 'item2-Foo',
        ]);

        $comp->{'ITEM1.X-ABLabel'} = 'ITEM1-Foo';

        foreach (['item2', 'ITEM1'] as $group) {
            $prop = $comp->{"$group.X-ABLabel"};
            self::assertInstanceOf(Property::class, $prop);
            self::assertSame("$group-Foo", (string) $prop);
            self::assertSame($group, $prop->group);
        }
    }

    public function testMagicIsset(): void
    {
        $comp = new VCalendar();

        $sub = $comp->createComponent('VEVENT');
        $comp->add($sub);

        $sub = $comp->createComponent('VTODO');
        $comp->add($sub);

        self::assertTrue(isset($comp->vevent));
        self::assertTrue(isset($comp->vtodo));
        self::assertFalse(isset($comp->vjournal));
    }

    public function testMagicSetScalar(): void
    {
        $comp = new VCalendar();
        $comp->myProp = 'myValue';

        self::assertInstanceOf(Property::class, $comp->MYPROP);
        self::assertEquals('myValue', (string) $comp->MYPROP);
    }

    public function testMagicSetScalarTwice(): void
    {
        $comp = new VCalendar([], false);
        $comp->myProp = 'myValue';
        $comp->myProp = 'myValue';

        self::assertCount(1, $comp->children());
        self::assertInstanceOf(Property::class, $comp->MYPROP);
        self::assertEquals('myValue', (string) $comp->MYPROP);
    }

    public function testMagicSetArray(): void
    {
        $comp = new VCalendar();
        $comp->ORG = ['Acme Inc', 'Section 9'];

        self::assertInstanceOf(Property::class, $comp->ORG);
        self::assertEquals(['Acme Inc', 'Section 9'], $comp->ORG->getParts());
    }

    public function testMagicSetComponent(): void
    {
        $comp = new VCalendar();

        // Note that 'myProp' is ignored here.
        $comp->myProp = $comp->createComponent('VEVENT');

        self::assertCount(1, $comp);

        self::assertEquals('VEVENT', $comp->VEVENT->name);
    }

    public function testMagicSetTwice(): void
    {
        $comp = new VCalendar([], false);

        $comp->VEVENT = $comp->createComponent('VEVENT');
        $comp->VEVENT = $comp->createComponent('VEVENT');

        self::assertCount(1, $comp->children());

        self::assertEquals('VEVENT', $comp->VEVENT->name);
    }

    public function testArrayAccessGet(): void
    {
        $comp = new VCalendar([], false);

        $event = $comp->createComponent('VEVENT');
        $event->summary = 'Event 1';

        $comp->add($event);

        $event2 = clone $event;
        $event2->summary = 'Event 2';

        $comp->add($event2);

        self::assertCount(2, $comp->children());
        self::assertTrue($comp->vevent[1] instanceof Component);
        self::assertEquals('Event 2', (string) $comp->vevent[1]->summary);
    }

    public function testArrayAccessExists(): void
    {
        $comp = new VCalendar();

        $event = $comp->createComponent('VEVENT');
        $event->summary = 'Event 1';

        $comp->add($event);

        $event2 = clone $event;
        $event2->summary = 'Event 2';

        $comp->add($event2);

        self::assertTrue(isset($comp->vevent[0]));
        self::assertTrue(isset($comp->vevent[1]));
    }

    public function testArrayAccessSet(): void
    {
        $this->expectException(\LogicException::class);
        $comp = new VCalendar();
        $comp['hey'] = 'hi there';
    }

    public function testArrayAccessUnset(): void
    {
        $this->expectException(\LogicException::class);
        $comp = new VCalendar();
        unset($comp[0]);
    }

    public function testAddScalar(): void
    {
        $comp = new VCalendar([], false);

        $comp->add('myprop', 'value');

        self::assertCount(1, $comp->children());

        $bla = $comp->children()[0];

        self::assertTrue($bla instanceof Property);
        self::assertEquals('MYPROP', $bla->name);
        self::assertEquals('value', (string) $bla);
    }

    public function testAddScalarParams(): void
    {
        $comp = new VCalendar([], false);

        $comp->add('myprop', 'value', ['param1' => 'value1']);

        self::assertCount(1, $comp->children());

        $bla = $comp->children()[0];

        self::assertInstanceOf(Property::class, $bla);
        self::assertEquals('MYPROP', $bla->name);
        self::assertEquals('value', (string) $bla);

        self::assertCount(1, $bla->parameters());

        self::assertEquals('PARAM1', $bla->parameters['PARAM1']->name);
        self::assertEquals('value1', $bla->parameters['PARAM1']->getValue());
    }

    public function testAddComponent(): void
    {
        $comp = new VCalendar([], false);

        $comp->add($comp->createComponent('VEVENT'));

        self::assertCount(1, $comp->children());

        self::assertEquals('VEVENT', $comp->VEVENT->name);
    }

    public function testAddComponentTwice(): void
    {
        $comp = new VCalendar([], false);

        $comp->add($comp->createComponent('VEVENT'));
        $comp->add($comp->createComponent('VEVENT'));

        self::assertCount(2, $comp->children());

        self::assertEquals('VEVENT', $comp->VEVENT->name);
    }

    public function testAddArgFail(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $comp = new VCalendar();
        $comp->add($comp->createComponent('VEVENT'), 'hello');
    }

    public function testAddArgFail2(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $comp = new VCalendar();
        $comp->add([]);
    }

    public function testMagicUnset(): void
    {
        $comp = new VCalendar([], false);
        $comp->add($comp->createComponent('VEVENT'));

        unset($comp->vevent);

        self::assertCount(0, $comp->children());
    }

    public function testCount(): void
    {
        $comp = new VCalendar();
        self::assertEquals(1, $comp->count());
    }

    public function testChildren(): void
    {
        $comp = new VCalendar([], false);

        // Note that 'myProp' is ignored here.
        $comp->add($comp->createComponent('VEVENT'));
        $comp->add($comp->createComponent('VTODO'));

        $r = $comp->children();
        self::assertIsArray($r);
        self::assertCount(2, $r);
    }

    /**
     * @throws InvalidDataException
     */
    public function testGetComponents(): void
    {
        $comp = new VCalendar();

        $comp->add($comp->createProperty('FOO', 'BAR'));
        $comp->add($comp->createComponent('VTODO'));

        $r = $comp->getComponents();
        self::assertIsArray($r);
        self::assertCount(1, $r);
        self::assertEquals('VTODO', $r[0]->name);
    }

    public function testSerialize(): void
    {
        $comp = new VCalendar([], false);
        self::assertEquals("BEGIN:VCALENDAR\r\nEND:VCALENDAR\r\n", $comp->serialize());
    }

    public function testSerializeChildren(): void
    {
        $comp = new VCalendar([], false);
        $event = $comp->add($comp->createComponent('VEVENT'));
        unset($event->DTSTAMP, $event->UID);
        $todo = $comp->add($comp->createComponent('VTODO'));
        unset($todo->DTSTAMP, $todo->UID);

        $str = $comp->serialize();

        self::assertEquals("BEGIN:VCALENDAR\r\nBEGIN:VEVENT\r\nEND:VEVENT\r\nBEGIN:VTODO\r\nEND:VTODO\r\nEND:VCALENDAR\r\n", $str);
    }

    public function testSerializeOrderCompAndProp(): void
    {
        $comp = new VCalendar([], false);
        $comp->add($event = $comp->createComponent('VEVENT'));
        $comp->add('PROP1', 'BLABLA');
        $comp->add('VERSION', '2.0');
        $comp->add($comp->createComponent('VTIMEZONE'));

        unset($event->DTSTAMP, $event->UID);
        $str = $comp->serialize();

        self::assertEquals("BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPROP1:BLABLA\r\nBEGIN:VTIMEZONE\r\nEND:VTIMEZONE\r\nBEGIN:VEVENT\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n", $str);
    }

    public function testAnotherSerializeOrderProp(): void
    {
        $prop4s = ['1', '2', '3', '4', '5', '6', '7', '8', '9', '10'];

        $comp = new VCard([], false);

        $comp->__set('SOMEPROP', 'FOO');
        $comp->__set('ANOTHERPROP', 'FOO');
        $comp->__set('THIRDPROP', 'FOO');
        foreach ($prop4s as $prop4) {
            $comp->add('PROP4', 'FOO '.$prop4);
        }
        $comp->__set('PROPNUMBERFIVE', 'FOO');
        $comp->__set('PROPNUMBERSIX', 'FOO');
        $comp->__set('PROPNUMBERSEVEN', 'FOO');
        $comp->__set('PROPNUMBEREIGHT', 'FOO');
        $comp->__set('PROPNUMBERNINE', 'FOO');
        $comp->__set('PROPNUMBERTEN', 'FOO');
        $comp->__set('VERSION', '2.0');
        $comp->__set('UID', 'FOO');

        $str = $comp->serialize();

        self::assertEquals("BEGIN:VCARD\r\nVERSION:2.0\r\nSOMEPROP:FOO\r\nANOTHERPROP:FOO\r\nTHIRDPROP:FOO\r\nPROP4:FOO 1\r\nPROP4:FOO 2\r\nPROP4:FOO 3\r\nPROP4:FOO 4\r\nPROP4:FOO 5\r\nPROP4:FOO 6\r\nPROP4:FOO 7\r\nPROP4:FOO 8\r\nPROP4:FOO 9\r\nPROP4:FOO 10\r\nPROPNUMBERFIVE:FOO\r\nPROPNUMBERSIX:FOO\r\nPROPNUMBERSEVEN:FOO\r\nPROPNUMBEREIGHT:FOO\r\nPROPNUMBERNINE:FOO\r\nPROPNUMBERTEN:FOO\r\nUID:FOO\r\nEND:VCARD\r\n", $str);
    }

    public function testInstantiateWithChildren(): void
    {
        $comp = new VCard([
            'ORG' => ['Acme Inc.', 'Section 9'],
            'FN' => 'Finn The Human',
        ]);

        self::assertEquals(['Acme Inc.', 'Section 9'], $comp->ORG->getParts());
        self::assertEquals('Finn The Human', $comp->FN->getValue());
    }

    public function testInstantiateSubComponent(): void
    {
        $comp = new VCalendar();
        $event = $comp->createComponent('VEVENT', [
            $comp->createProperty('UID', '12345'),
        ]);
        $comp->add($event);

        self::assertEquals('12345', $comp->VEVENT->UID->getValue());
    }

    public function testRemoveByName(): void
    {
        $comp = new VCalendar([], false);
        $comp->add('prop1', 'val1');
        $comp->add('prop2', 'val2');
        $comp->add('prop2', 'val2');

        $comp->remove('prop2');
        self::assertFalse(isset($comp->prop2));
        self::assertTrue(isset($comp->prop1));
    }

    public function testRemoveByObj(): void
    {
        $comp = new VCalendar([], false);
        $comp->add('prop1', 'val1');
        $prop = $comp->add('prop2', 'val2');

        $comp->remove($prop);
        self::assertFalse(isset($comp->prop2));
        self::assertTrue(isset($comp->prop1));
    }

    public function testRemoveByObjInAnyOrder(): void
    {
        $comp = new VCalendar([], false);
        $values = static fn (): array => array_map(strval(...), $comp->select('A'));
        $a = [];
        for ($i = 0; $i < 6; ++$i) {
            $a[] = $comp->add('A', (string) $i);
        }

        $comp->remove($a[0]);
        $comp->remove($a[1]);
        self::assertSame([2 => '2', 3 => '3', 4 => '4', 5 => '5'], $values());
        $comp->remove($a[4]);
        $comp->remove($a[2]);
        self::assertSame([3 => '3', 5 => '5'], $values());
        $a[] = $comp->add('A', '6');
        $comp->remove($a[3]);
        $comp->remove($a[6]);
        $comp->remove($a[5]);
        self::assertSame([], $values());

        // A list built anew starts from its first key again.
        $comp->remove('A');
        $first = $comp->add('A', '7');
        $second = $comp->add('A', '8');
        $comp->remove($second);
        $comp->remove($first);
        self::assertSame([], $comp->children());

        $this->expectException(\InvalidArgumentException::class);
        $comp->remove($first);
    }

    /**
     * @throws InvalidDataException
     */
    public function testRemoveNotFound(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $comp = new VCalendar([], false);
        $prop = $comp->createProperty('A', 'B');
        $comp->remove($prop);
    }

    public function testRemoveSomethingElseThanANode(): void
    {
        $comp = new VCalendar([], false);
        $comp->add('A', 'B');
        $this->expectException(\InvalidArgumentException::class);
        @$comp->remove(null);
    }

    public function testRemoveChildren(): void
    {
        $comp = new VCalendar([], false);
        $a1 = $comp->add('A', '1');
        $comp->add('B', '1');
        $a2 = $comp->add('A', '2');
        $a3 = $comp->add('A', '3');
        $c = $comp->add('C', '1');

        $comp->removeChildren([$a1, $a3, $c]);
        self::assertSame([$a2], array_values($comp->select('A')));
        self::assertSame(['A', 'B'], array_map(fn ($child) => $child->name, $comp->children()));
    }

    public function testRemoveChildrenOfANodeAddedTwice(): void
    {
        $comp = new VCalendar([], false);
        $a = $comp->add('A', '1');
        $comp->add($a);
        $b = $comp->add('B', '1');

        $comp->removeChildren([$a]);
        self::assertSame([$b], $comp->children());
    }

    public function testRepairOfAComponentAddedTwiceToAVCard(): void
    {
        $vcard = new VCard(['VERSION' => '4.0', 'FN' => 'a', 'UID' => 'a']);
        $x = $vcard->add($vcard->createComponent('X'));
        $vcard->add($x);

        $messages = $vcard->validate(Node::REPAIR);
        self::assertSame([], $vcard->getComponents());
        self::assertCount(2, array_filter($messages, fn ($m) => str_contains($m['message'], 'cannot contain a X')));
    }

    public function testRemoveChildrenNotFoundRemovesNothing(): void
    {
        $comp = new VCalendar([], false);
        $a = $comp->add('A', '1');
        $stranger = $comp->createProperty('B', '1');

        try {
            $comp->removeChildren([$a, $stranger]);
            self::fail('Expected an exception');
        } catch (\InvalidArgumentException) {
        }
        self::assertSame([$a], $comp->children());
    }

    /**
     * @param string[] $componentList
     */
    #[DataProvider('ruleData')]
    public function testValidateRules(array $componentList, int $errorCount): void
    {
        $vcard = new VCard();

        $component = new FakeComponent($vcard, 'Hi', [], false);
        foreach ($componentList as $v) {
            $component->add($v, 'Hello.');
        }

        self::assertCount($errorCount, $component->validate());
    }

    public function testValidateRepair(): void
    {
        $vcard = new VCard();

        $component = new FakeComponent($vcard, 'Hi', [], false);
        $component->validate(Component::REPAIR);
        self::assertEquals('yow', $component->BAR->getValue());
    }

    public function testValidateRepairShouldNotDeduplicatePropertiesWhenValuesDiffer(): void
    {
        $vcard = new VCard();

        $component = new FakeComponent($vcard, 'WithDuplicateGIR', []);
        $component->add('BAZ', 'BAZ');
        $component->add('GIR', 'VALUE1');
        $component->add('GIR', 'VALUE2'); // Different values

        $messages = $component->validate(Component::REPAIR);

        self::assertCount(1, $messages);
        self::assertEquals(3, $messages[0]['level']);
        self::assertCount(2, $component->GIR);
    }

    public function testValidateRepairShouldNotDeduplicatePropertiesWhenParametersDiffer(): void
    {
        $vcard = new VCard();

        $component = new FakeComponent($vcard, 'WithDuplicateGIR', []);
        $component->add('BAZ', 'BAZ');
        $component->add('GIR', 'VALUE')->add('PARAM', '1');
        $component->add('GIR', 'VALUE')->add('PARAM', '2'); // Same value but different parameters

        $messages = $component->validate(Component::REPAIR);

        self::assertCount(1, $messages);
        self::assertEquals(3, $messages[0]['level']);
        self::assertCount(2, $component->GIR);
    }

    public function testValidateRepairShouldDeduplicatePropertiesWhenValuesAndParametersAreEqual(): void
    {
        $vcard = new VCard();

        $component = new FakeComponent($vcard, 'WithDuplicateGIR', []);
        $component->add('BAZ', 'BAZ');
        $component->add('GIR', 'VALUE')->add('PARAM', 'P');
        $component->add('GIR', 'VALUE')->add('PARAM', 'P');

        $messages = $component->validate(Component::REPAIR);

        self::assertCount(1, $messages);
        self::assertEquals(1, $messages[0]['level']);
        self::assertCount(1, $component->GIR);
    }

    public function testValidateRepairShouldDeduplicatePropertiesWhenValuesAreEqual(): void
    {
        $vcard = new VCard();

        $component = new FakeComponent($vcard, 'WithDuplicateGIR', []);
        $component->add('BAZ', 'BAZ');
        $component->add('GIR', 'VALUE');
        $component->add('GIR', 'VALUE');

        $messages = $component->validate(Component::REPAIR);

        self::assertCount(1, $messages);
        self::assertEquals(1, $messages[0]['level']);
        self::assertCount(1, $component->GIR);
    }

    public function testValidateRepairWithAPropertyRemovedDuringValidation(): void
    {
        $vcal = Reader::read("BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:x\r\nBEGIN:VEVENT\r\nUID:a\r\n"
            ."DTSTAMP:20260101T000000Z\r\nDTSTART:20351005T090000Z\r\nRRULE:COUNT=3\r\n"
            ."RRULE:FREQ=DAILY;COUNT=5\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n");

        $messages = $vcal->validate(Node::PROFILE_CALDAV | Node::REPAIR);

        self::assertCount(1, $vcal->VEVENT->select('RRULE'));
        self::assertSame('FREQ=DAILY;COUNT=5', (string) $vcal->VEVENT->RRULE);
        foreach ($messages as $message) {
            self::assertStringNotContainsString('RRULE MUST NOT appear more than once', $message['message']);
        }
    }

    public static function ruleData(): array
    {
        return [
            [[], 2],
            [['FOO'], 3],
            [['BAR'], 1],
            [['BAZ'], 1],
            [['BAR', 'BAZ'], 0],
            [['BAR', 'BAZ', 'ZIM'], 0],
            [['BAR', 'BAZ', 'ZIM', 'GIR'], 0],
            [['BAR', 'BAZ', 'ZIM', 'GIR', 'GIR'], 1],
        ];
    }

    public function testDefaultsAreOnlyBuiltForARepair(): void
    {
        $component = new class(new VCard(), 'Hi', [], false) extends FakeComponent {
            public int $defaultsBuilt = 0;

            public function getValidationRules(): array
            {
                return ['FOO' => '1', 'BAR' => '1', 'BAZ' => '1'];
            }

            public function getDefaults(): array
            {
                ++$this->defaultsBuilt;

                return ['FOO' => 'a', 'BAR' => 'b', 'BAZ' => 'c'];
            }
        };

        self::assertCount(3, $component->validate());
        self::assertSame(0, $component->defaultsBuilt);
        self::assertCount(3, $component->validate(Component::REPAIR));
        self::assertSame(1, $component->defaultsBuilt);
        self::assertSame(['a', 'b', 'c'], array_map(strval(...), $component->children()));
        self::assertSame([], $component->validate(Component::REPAIR));
        self::assertSame(1, $component->defaultsBuilt);
    }

    public function testReadOfTheOnlyMatchForgetsTheEarlierMatches(): void
    {
        $component = new VCalendar([], false);
        $first = $component->add('X-A', '1');
        $second = $component->add('X-A', '2');
        self::assertCount(2, $component->{'X-A'});
        self::assertSame($second, $component->{'X-A'}[1]);

        $component->remove($second);

        self::assertSame($first, $component->{'X-A'});
        self::assertCount(1, $component->{'X-A'});
        self::assertSame([$first], iterator_to_array($component->{'X-A'}));
        self::assertFalse(isset($component->{'X-A'}[1]));

        // A copy goes over itself, not over the node it comes from.
        $copy = clone $component->{'X-A'};
        self::assertSame([$copy], iterator_to_array($copy));
    }
}

class FakeComponent extends Component
{
    public function getValidationRules(): array
    {
        return [
            'FOO' => '0',
            'BAR' => '1',
            'BAZ' => '+',
            'ZIM' => '*',
            'GIR' => '?',
        ];
    }

    public function getDefaults(): array
    {
        return [
            'BAR' => 'yow',
        ];
    }
}
