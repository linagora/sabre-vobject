<?php

namespace Sabre\VObject;

use Sabre\Xml;

/**
 * Component.
 *
 * A component represents a group of properties, such as VCALENDAR, VEVENT, or
 * VCARD.
 *
 * @copyright Copyright (C) fruux GmbH (https://fruux.com/)
 * @author Evert Pot (http://evertpot.com/)
 * @license http://sabre.io/license/ Modified BSD License
 *
 * @property Property\FlatText UID
 */
class Component extends Node
{
    /**
     * Component name.
     *
     * This will contain a string such as VEVENT, VTODO, VCALENDAR, VCARD.
     */
    public string $name;

    /**
     * A list of properties and/or sub-components.
     *
     * @var array<string, Component|Property>
     */
    protected array $children = [];

    /**
     * The names in $children whose nodes are shared with the copies of this
     * component, see shareChildren().
     *
     * @var array<string, true>
     */
    private array $sharedNames = [];

    /**
     * Where childKey() starts to look for the first child left of a name: the
     * places before it are those of removed children.
     *
     * @var array<string, int>
     */
    private array $firstKeys = [];

    /**
     * Bumped when a VTIMEZONE child, or the TZID of a VTIMEZONE child, is
     * added or removed: TimeZoneUtil indexes the VTIMEZONEs of a document by
     * TZID, and rebuilds its index when this changes.
     */
    private int $vtimezoneRevision = 0;

    /**
     * Creates a new component.
     *
     * You can specify the children either in key=>value syntax, in which case
     * properties will automatically be created, or you can just pass a list of
     * Component and Property object.
     *
     * By default, a set of sensible values will be added to the component. For
     * an iCalendar object, this may be something like CALSCALE:GREGORIAN. To
     * ensure that this does not happen, set $defaults to false.
     *
     * @param string|null $name such as VCALENDAR, VEVENT
     */
    public function __construct(Document $root, ?string $name, array $children = [], bool $defaults = true)
    {
        $this->name = isset($name) ? strtoupper($name) : '';
        $this->root = $root;

        if ($defaults) {
            // This is a terribly convoluted way to do this, but this ensures
            // that the order of properties as they are specified in both
            // defaults and the childrens list, are inserted in the object in a
            // natural way.
            $list = $this->getDefaults();
            $nodes = [];
            foreach ($children as $key => $value) {
                if ($value instanceof Node) {
                    if (isset($list[$value->name])) {
                        unset($list[$value->name]);
                    }
                    $nodes[] = $value;
                } else {
                    $list[$key] = $value;
                }
            }
            foreach ($list as $key => $value) {
                $this->add($key, $value);
            }
            foreach ($nodes as $node) {
                $this->add($node);
            }
        } else {
            foreach ($children as $k => $child) {
                if ($child instanceof Node) {
                    // Component or Property
                    $this->add($child);
                } else {
                    // Property key=>value
                    $this->add($k, $child);
                }
            }
        }
    }

    /**
     * Adds a new property or component, and returns the new item.
     *
     * This method has 3 possible signatures:
     *
     * add(Component $comp) // Adds a new component
     * add(Property $prop)  // Adds a new property
     * add($name, $value, array $parameters = []) // Adds a new property
     * add($name, array $children = []) // Adds a new component
     * by name.
     */
    public function add(): Node
    {
        $arguments = func_get_args();

        if ($arguments[0] instanceof Node) {
            if (isset($arguments[1])) {
                throw new \InvalidArgumentException('The second argument must not be specified, when passing a VObject Node');
            }
            $arguments[0]->parent = $this;
            // The node now belongs to this document (it may come from
            // another one, e.g. a clone of one of its components).
            if (!$arguments[0] instanceof Document && $arguments[0]->root !== $this->root) {
                $arguments[0]->setRoot($this->root);
            }
            $newNode = $arguments[0];
        } elseif (is_string($arguments[0])) {
            $newNode = call_user_func_array([$this->root, 'create'], $arguments);
            // As for a node passed in: a VTIMEZONE added by name must tell
            // the document when its TZID or observances change.
            $newNode->parent = $this;
        } else {
            throw new \InvalidArgumentException('The first argument must either be a \\Sabre\\VObject\\Node or a string');
        }

        /** @var Component|Property|Parameter $newNode */
        $name = $newNode->name;
        $this->vtimezoneChanged($name);
        if ($this->sharedNames) {
            $this->ownChildren($name);
        }
        if (isset($this->children[$name])) {
            $this->children[$name][] = $newNode;
        } else {
            $this->children[$name] = [$newNode];
        }

        return $newNode;
    }

    /**
     * This method removes a component or property from this component.
     *
     * You can either specify the item by name (like DTSTART), in which case
     * all properties/components with that name will be removed, or you can
     * pass an instance of a property or component, in which case only that
     * exact item will be removed.
     *
     * @param string|Property|Component $item
     */
    public function remove($item): void
    {
        if (is_string($item)) {
            // If there's no dot in the name, it's an exact property name,
            // we can just wipe out all those properties.
            //
            if (!str_contains($item, '.')) {
                $this->vtimezoneChanged(strtoupper($item));
                $name = strtoupper($item);
                unset($this->children[$name], $this->sharedNames[$name], $this->firstKeys[$name]);

                return;
            }
            // If there was a dot, we need to ask select() to help us out and
            // then we just call remove recursively.
            $this->removeChildren($this->select($item));
        } else {
            // add() files a node under its exact name, which may hold
            // characters select() would interpret (e.g. a dot).
            // Searched before the unset, so that the list is not copied
            // while it is iterated.
            $k = $this->childKey($item);
            if (false !== $k) {
                $this->vtimezoneChanged($item->name);
                unset($this->children[$item->name][$k]);

                return;
            }

            throw new \InvalidArgumentException('The item you passed to remove() was not a child of this component');
        }
    }

    /**
     * The key of a child in the list of its name, or false if it is not a
     * child of this component.
     *
     * The first one left is looked at first: when the children are removed in
     * their order, array_search() goes through the place of each one already
     * removed.
     *
     * @param Component|Property|null $item remove() has no type: anything that
     *                                      is not a node is not a child
     */
    private function childKey(mixed $item): int|false
    {
        $name = (string) $item->name;
        if (!isset($this->children[$name]) || [] === $this->children[$name]) {
            return false;
        }
        $this->ownChildren($name);
        $first = $this->firstKeys[$name] ?? 0;
        $last = array_key_last($this->children[$name]);
        while ($first < $last && !isset($this->children[$name][$first])) {
            ++$first;
        }
        $this->firstKeys[$name] = $first;
        if (($this->children[$name][$first] ?? null) === $item) {
            return $first;
        }

        return array_search($item, $this->children[$name], true);
    }

    /**
     * Removes several children at once, in one pass over each list of
     * children of the same name: removing n of them one by one with remove()
     * costs O(n²).
     *
     * @internal
     *
     * @param Node[] $items
     */
    public function removeChildren(array $items): void
    {
        $removed = [];
        foreach ($items as $item) {
            $removed[$item->name][spl_object_id($item)] = true;
        }
        $groups = [];
        foreach ($removed as $name => $ids) {
            $this->ownChildren((string) $name);
            $found = [];
            $groups[$name] = array_filter(
                $this->children[$name] ?? [],
                static function (Node $child) use ($ids, &$found) {
                    $id = spl_object_id($child);
                    if (!isset($ids[$id])) {
                        return true;
                    }
                    // A node added twice is filed twice, and removed with
                    // all its copies.
                    $found[$id] = true;

                    return false;
                }
            );
            if (count($found) !== count($ids)) {
                throw new \InvalidArgumentException('The item you passed to removeChildren() was not a child of this component');
            }
        }
        // Nothing is removed unless all of them are children.
        foreach ($groups as $name => $kept) {
            $this->vtimezoneChanged((string) $name);
            $this->children[$name] = $kept;
            unset($this->firstKeys[$name]);
        }
    }

    /**
     * Returns a flat list of all the properties and components in this
     * component.
     */
    public function children(): array
    {
        $this->ownAllChildren();

        return $this->allChildren();
    }

    /**
     * children(), without copying the shared ones: they must not be returned
     * nor changed.
     *
     * @return list<Component|Property>
     */
    private function allChildren(): array
    {
        // One merge of all the groups: merging them one at a time copies
        // the list built so far for each name, quadratic in their number.
        return $this->children ? array_merge(...array_values($this->children)) : [];
    }

    /**
     * Shares the children of this component with its copies: cloning it no
     * longer copies them. A component, this one included, gets copies of its
     * own of the children of a name when they are first read or changed,
     * which makes many copies of the same component cost little when most of
     * their children are only serialized.
     *
     * The shared nodes must not be changed any more: call this on a component
     * none of whose children is referenced elsewhere.
     *
     * Only for the classes of the library: another one, see
     * Document::$componentMap, may read $children itself, or override
     * children(). Its copies keep being full ones.
     *
     * @internal
     */
    public function shareChildren(): void
    {
        if (!in_array(static::class, [self::class, Component\VEvent::class, Component\VTimeZone::class], true)) {
            return;
        }
        $this->sharedNames = array_fill_keys(array_keys($this->children), true);
    }

    /**
     * Gives this component its own copies of its children of that name, if
     * they are shared.
     */
    private function ownChildren(string $name): void
    {
        if (!isset($this->sharedNames[$name])) {
            return;
        }
        unset($this->sharedNames[$name]);
        $copies = [];
        $copyOf = [];
        foreach ($this->children[$name] as $key => $child) {
            $copy = clone $child;
            $copy->parent = $this;
            $copy->setRoot($this->root);
            $copies[$key] = $copy;
            $copyOf[spl_object_id($child)] = $copy;
        }
        foreach ($copies as $copy) {
            // Set by __get(): it goes over the copies too.
            if (null !== $copy->iterator) {
                $copy->iterator = new ElementList(array_map(
                    static fn (Node $node) => $copyOf[spl_object_id($node)] ?? $node,
                    $copy->iterator->getArrayCopy()
                ));
            }
        }
        $this->children[$name] = $copies;
    }

    /**
     * For a method that gives out the nodes of $children itself.
     */
    protected function ownAllChildren(): void
    {
        foreach (array_keys($this->sharedNames) as $name) {
            $this->ownChildren($name);
        }
    }

    /**
     * This method only returns a list of sub-components. Properties are
     * ignored.
     */
    public function getComponents(): array
    {
        $this->ownAllChildren();
        $result = [];

        foreach ($this->children as $childGroup) {
            foreach ($childGroup as $child) {
                if ($child instanceof self) {
                    $result[] = $child;
                }
            }
        }

        return $result;
    }

    /**
     * Returns an array with elements that match the specified name.
     *
     * This function is also aware of MIME-Directory groups (as they appear in
     * vcards). This means that if a property is grouped as "HOME.EMAIL", it
     * will also be returned when searching for just "EMAIL". If you want to
     * search for a property in a specific group, you can select on the entire
     * string ("HOME.EMAIL"). If you want to search on a specific property that
     * has not been assigned a group, specify ".EMAIL".
     */
    public function select(string $name): array
    {
        $group = null;
        $name = strtoupper($name);
        if (str_contains($name, '.')) {
            [$group, $name] = explode('.', $name, 2);
        }
        if ('' === $name) {
            $name = null;
        }

        if (!is_null($name)) {
            if ($this->sharedNames) {
                $this->ownChildren($name);
            }
            $result = $this->children[$name] ?? [];

            if (is_null($group)) {
                return $result;
            }

            // If we have a group filter as well, we need to narrow it down
            // more.
            return array_filter(
                $result,
                fn ($child) => $child instanceof Property && (null !== $child->group ? strtoupper($child->group) : '') === $group
            );
        }

        // If we got to this point, it means there was no 'name' specified for
        // searching, implying that this is a group-only search.
        $this->ownAllChildren();
        $result = [];
        foreach ($this->children as $childGroup) {
            foreach ($childGroup as $child) {
                if ($child instanceof Property && (null !== $child->group ? strtoupper($child->group) : '') === $group) {
                    $result[] = $child;
                }
            }
        }

        return $result;
    }

    /**
     * The first property of that name. The parser accepts a component with
     * the name of a property, which may come first: it is skipped.
     *
     * @internal
     */
    public function firstProperty(string $name): ?Property
    {
        foreach ($this->select($name) as $child) {
            if ($child instanceof Property) {
                return $child;
            }
        }

        return null;
    }

    /**
     * Turns the object back into a serialized blob.
     */
    public function serialize(): string
    {
        $str = 'BEGIN:'.$this->name."\r\n";

        /**
         * Gives a component a 'score' for sorting purposes.
         *
         * This is solely used by the childrenSort method.
         *
         * A higher score means the item will be lower in the list.
         * To avoid score collisions, each "score category" has a reasonable
         * space to accommodate elements. The $key is added to the $score to
         * preserve the original relative order of elements.
         *
         * @param int   $key
         * @param array $array
         *
         * @return int
         */
        $sortScore = function (int $key, array $array): ?int {
            if ($array[$key] instanceof Component) {
                // We want to encode VTIMEZONE first, this is a personal
                // preference.
                if ('VTIMEZONE' === $array[$key]->name) {
                    $score = 300000000;
                } else {
                    $score = 400000000;
                }

                return $score + $key;
            }
            // Properties get encoded first
            // VCARD version 4.0 wants the VERSION property to appear first
            if ($array[$key] instanceof Property) {
                if ('VERSION' === $array[$key]->name) {
                    $score = 100000000;
                } else {
                    // All other properties
                    $score = 200000000;
                }

                return $score + $key;
            }

            return 0;
        };

        $children = $this->sharedNames ? $this->allChildren() : $this->children();
        $tmp = $children;
        uksort(
            $children,
            function ($a, $b) use ($sortScore, $tmp): int {
                $sA = $sortScore($a, $tmp);
                $sB = $sortScore($b, $tmp);

                return $sA - $sB;
            }
        );

        foreach ($children as $child) {
            $str .= $child->serialize();
        }
        $str .= 'END:'.$this->name."\r\n";

        return $str;
    }

    /**
     * Before this component is written in JSON or XML: the text of a date with
     * a TZID may depend on the VTIMEZONEs of the document it is in, so these
     * are not read as shared nodes. The other ones stay shared.
     */
    private function ownZonedDates(): void
    {
        foreach (array_keys($this->sharedNames) as $name) {
            foreach ($this->children[$name] ?? [] as $child) {
                if ($child instanceof Property\ICalendar\DateTime && isset($child['TZID'])) {
                    $this->ownChildren($name);
                    break;
                }
            }
        }
    }

    /**
     * This method returns an array, with the representation as it should be
     * encoded in JSON. This is used to create jCard or jCal documents.
     */
    #[\ReturnTypeWillChange]
    public function jsonSerialize(): array
    {
        $this->ownZonedDates();
        $components = [];
        $properties = [];

        foreach ($this->children as $childGroup) {
            foreach ($childGroup as $child) {
                if ($child instanceof self) {
                    $components[] = $child->jsonSerialize();
                } else {
                    $properties[] = $child->jsonSerialize();
                }
            }
        }

        return [
            strtolower($this->name),
            $properties,
            $components,
        ];
    }

    /**
     * This method serializes the data into XML. This is used to create xCard or
     * xCal documents.
     *
     * @param Xml\Writer $writer XML writer
     */
    public function xmlSerialize(Xml\Writer $writer): void
    {
        $this->ownZonedDates();
        $components = [];
        $properties = [];

        foreach ($this->children as $childGroup) {
            foreach ($childGroup as $child) {
                if ($child instanceof self) {
                    $components[] = $child;
                } else {
                    $properties[] = $child;
                }
            }
        }

        $writer->startElement(strtolower($this->name));

        if ([] !== $properties) {
            $writer->startElement('properties');

            foreach ($properties as $property) {
                $property->xmlSerialize($writer);
            }

            $writer->endElement();
        }

        if ([] !== $components) {
            $writer->startElement('components');

            foreach ($components as $component) {
                $component->xmlSerialize($writer);
            }

            $writer->endElement();
        }

        $writer->endElement();
    }

    /**
     * This method should return a list of default property values.
     */
    protected function getDefaults(): array
    {
        return [];
    }

    /* Magic property accessors {{{ */

    /**
     * Using 'get' you will either get a property or component.
     *
     * If there were no child-elements found with the specified name,
     * null is returned.
     *
     * To use this, this may look something like this:
     *
     * $event = $calendar->VEVENT;
     *
     * @return Property|Component
     */
    public function __get(string $name): ?Node
    {
        if ('children' === $name) {
            throw new \RuntimeException('Starting sabre/vobject 4.0 the children property is now protected. You should use the children() method instead');
        }

        $matches = $this->select($name);
        if (0 === count($matches)) {
            return null;
        }
        $firstMatch = current($matches);
        /* @var $firstMatch Property */
        if (1 === count($matches)) {
            // Without an iterator a node goes over itself. The one of an
            // earlier read, with other matches, must not stay.
            $firstMatch->iterator = null;
        } else {
            $firstMatch->setIterator(new ElementList(array_values($matches)));
        }

        return $firstMatch;
    }

    /**
     * This method checks if a sub-element with the specified name exists.
     */
    public function __isset(string $name): bool
    {
        $key = strtoupper($name);
        // A dot separates a group, and an empty name stands for all of them:
        // select() reads those.
        if (isset($this->sharedNames[$key]) && '' !== $key && !str_contains($key, '.')) {
            // Nothing is returned: they stay shared.
            return count($this->children[$key]) > 0;
        }
        $matches = $this->select($name);

        return count($matches) > 0;
    }

    /**
     * Using the setter method you can add properties or subcomponents.
     *
     * You can either pass a Component, Property
     * object, or a string to automatically create a Property.
     *
     * If the item already exists, it will be removed. If you want to add
     * a new item with the same name, always use the add() method.
     */
    public function __set(string $name, $value): void
    {
        $name = strtoupper($name);
        $this->remove($name);
        if ($value instanceof self || $value instanceof Property) {
            $this->add($value);
        } else {
            $this->add($name, $value);
        }
    }

    /**
     * Removes all properties and components within this component with the
     * specified name.
     */
    public function __unset(string $name): void
    {
        $this->remove($name);
    }

    /* }}} */

    protected function setRoot(?Component $root): void
    {
        parent::setRoot($root);
        foreach ($this->children as $childName => $childGroup) {
            if (isset($this->sharedNames[$childName])) {
                continue;
            }
            foreach ($childGroup as $child) {
                $child->setRoot($root);
            }
        }
    }

    /**
     * This method is automatically called when the object is cloned.
     * Specifically, this will ensure all child elements are also cloned.
     */
    public function __clone()
    {
        if (null !== self::$cloneRoot) {
            $this->root = self::$cloneRoot;
        }
        foreach ($this->children as $childName => $childGroup) {
            if (isset($this->sharedNames[$childName])) {
                continue;
            }
            foreach ($childGroup as $key => $child) {
                $clonedChild = clone $child;
                $clonedChild->parent = $this;
                $clonedChild->root = $this->root;
                $this->children[$childName][$key] = $clonedChild;
            }
        }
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
     *
     * It is also possible to specify defaults and severity levels for
     * violating the rule.
     *
     * See the VEVENT implementation for getValidationRules for a more complex
     * example.
     */
    public function getValidationRules(): array
    {
        return [];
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
        $rules = $this->getValidationRules();
        // Built for the first property that is repaired with one.
        $defaults = null;

        $propertyCounters = [];

        // The lists are merged once: merging them one at a time is
        // quadratic when each child has a message.
        $messageLists = [];
        // The properties whose name is repaired and the recurrence rules that
        // cannot be, removed in one step.
        $removed = [];

        foreach ($this->children() as $child) {
            if ($child instanceof Property) {
                // Done here, so that only the node in the tree is validated.
                [$replacement, $nameMessages] = $child->nameReplacement($options);
                $messageLists[] = $nameMessages;
                if (null === $replacement) {
                    continue;
                }
                if ($replacement !== $child) {
                    $this->add($replacement);
                    $removed[] = $child;
                    $child = $replacement;
                }
            }
            // Not a class of the application, which may override validate().
            if (Property\ICalendar\Recur::class === $child::class) {
                [$kept, $messageLists[]] = $child->validateRule($options);
                if (!$kept) {
                    $removed[] = $child;
                }
                continue;
            }
            $messageLists[] = $child->validate($options);
        }
        $this->removeChildren($removed);
        $messages = array_merge([], ...$messageLists);

        // Counting once the children are validated, as repairing them may
        // remove some (e.g. an RRULE without FREQ).
        foreach ($this->children() as $child) {
            $name = strtoupper((string) $child->name);
            $propertyCounters[$name] = ($propertyCounters[$name] ?? 0) + 1;
        }

        foreach ($rules as $propName => $rule) {
            switch ($rule) {
                case '0':
                    if (isset($propertyCounters[$propName])) {
                        $messages[] = [
                            'level' => 3,
                            'message' => $propName.' MUST NOT appear in a '.$this->name.' component',
                            'node' => $this,
                        ];
                    }
                    break;
                case '1':
                    if (!isset($propertyCounters[$propName]) || 1 !== $propertyCounters[$propName]) {
                        $repaired = false;
                        if ($options & self::REPAIR) {
                            if (!isset($propertyCounters[$propName])) {
                                // A missing property gets its default.
                                $defaults ??= $this->getDefaults();
                                if (isset($defaults[$propName])) {
                                    $this->add($propName, $defaults[$propName]);
                                    $repaired = true;
                                }
                            } else {
                                // Duplicates are only merged when they are
                                // all the same; adding a default would just
                                // add one more copy.
                                $properties = $this->select($propName);
                                $serialized = array_map(fn (Node $property) => $property->serialize(), $properties);
                                if (1 === count(array_unique($serialized))) {
                                    // The first one is kept in place, the
                                    // others dropped in one step: removing
                                    // them one by one is quadratic.
                                    $this->vtimezoneChanged($propName);
                                    $this->children[$propName] = [reset($properties)];
                                    unset($this->firstKeys[$propName]);
                                    $repaired = true;
                                }
                            }
                        }
                        $messages[] = [
                            'level' => $repaired ? 1 : 3,
                            'message' => $propName.' MUST appear exactly once in a '.$this->name.' component',
                            'node' => $this,
                        ];
                    }
                    break;
                case '+':
                    if (!isset($propertyCounters[$propName]) || $propertyCounters[$propName] < 1) {
                        $messages[] = [
                            'level' => 3,
                            'message' => $propName.' MUST appear at least once in a '.$this->name.' component',
                            'node' => $this,
                        ];
                    }
                    break;
                case '*':
                    break;
                case '?':
                    if (isset($propertyCounters[$propName]) && $propertyCounters[$propName] > 1) {
                        $level = 3;

                        // We try to repair the same property appearing multiple times with the exact same value
                        // by removing the duplicates and keeping only one property
                        if ($options & self::REPAIR) {
                            $properties = [];
                            foreach ($this->select($propName) as $property) {
                                $properties[self::duplicateKey($property)] ??= $property;
                            }
                            $properties = array_values($properties);

                            if (1 === count($properties)) {
                                $this->remove($propName);
                                $this->add($properties[0]);

                                $level = 1;
                            }
                        }

                        $messages[] = [
                            'level' => $level,
                            'message' => $propName.' MUST NOT appear more than once in a '.$this->name.' component',
                            'node' => $this,
                        ];
                    }
                    break;
            }
        }

        return $messages;
    }

    /**
     * Two nodes are duplicates when they are written the same way, whatever
     * the order of their parameters. Comparing the objects would also compare
     * the line they were read from, and it cycles through the parent of a
     * parameter on a clone.
     */
    /**
     * @internal for TimeZoneUtil: changes when a VTIMEZONE child, or a child
     * of one or of an observance (STANDARD, DAYLIGHT) of one, is added or
     * removed. A value changed in place (setValue()) does not change it.
     */
    public function getVTimeZoneRevision(): int
    {
        return $this->vtimezoneRevision;
    }

    private function vtimezoneChanged(string $childName): void
    {
        if ('VTIMEZONE' === strtoupper($childName)) {
            ++$this->vtimezoneRevision;
        } elseif ($this instanceof Component\VTimeZone) {
            // Its TZID, its observances and the names some clients add tell
            // which zone it is.
            if ($this->parent instanceof self) {
                ++$this->parent->vtimezoneRevision;
            }
        } elseif ($this->parent instanceof Component\VTimeZone && $this->parent->parent instanceof self) {
            // An observance: its dates, rule and offsets.
            ++$this->parent->parent->vtimezoneRevision;
        }
    }

    private static function duplicateKey(Node $node): string
    {
        if (!$node instanceof Property) {
            return $node->serialize();
        }
        $parameters = array_map(static fn (Parameter $parameter) => $parameter->serialize(), $node->parameters);
        sort($parameters);

        return implode(';', [(string) $node->group, (string) $node->name, ...$parameters]).':'.$node->getRawMimeDirValue();
    }

    /**
     * Call this method on a document if you're done using it.
     *
     * It's intended to remove all circular references, so PHP can easily clean
     * it up.
     */
    public function destroy(): void
    {
        parent::destroy();
        foreach ($this->children as $childName => $childGroup) {
            if (isset($this->sharedNames[$childName])) {
                continue;
            }
            foreach ($childGroup as $child) {
                $child->destroy();
            }
        }
        $this->children = [];
        $this->sharedNames = [];
        $this->firstKeys = [];
        ++$this->vtimezoneRevision;
    }
}
