<?php

namespace Sabre\VObject;

use Sabre\Xml;

/**
 * Property.
 *
 * A property is always in a KEY:VALUE structure, and may optionally contain
 * parameters.
 *
 * @copyright Copyright (C) fruux GmbH (https://fruux.com/)
 * @author Evert Pot (http://evertpot.com/)
 * @license http://sabre.io/license/ Modified BSD License
 */
abstract class Property extends Node implements \Stringable
{
    /**
     * List of parameters.
     */
    public array $parameters = [];

    /**
     * Current value.
     */
    protected $value;

    /**
     * In case this is a multi-value property. This string will be used as a
     * delimiter.
     */
    public string $delimiter = ';';

    /**
     * The line number in the original iCalendar / vCard file
     *   that corresponds with the current node
     *   if the node was read from a file.
     */
    public ?int $lineIndex;

    /**
     * The line string from the original iCalendar / vCard file
     *   that corresponds with the current node
     *   if the node was read from a file.
     */
    public ?string $lineString;

    /**
     * Creates the generic property.
     *
     * Parameters must be specified in key=>value syntax.
     *
     * @param Component         $root       The root document
     * @param string|array|null $value
     * @param array             $parameters List of parameters
     * @param string|null       $group      The vcard property group
     */
    public function __construct(public ?Component $root, /**
     * Property name.
     *
     * This will contain a string such as DTSTART, SUMMARY, FN.
     */
        public ?string $name, $value = null, array $parameters = [], public ?string $group = null, ?int $lineIndex = null, ?string $lineString = null)
    {
        foreach ($parameters as $k => $v) {
            $this->add($k, $v);
        }

        if (!is_null($value)) {
            $this->setValue($value);
        }

        if (!is_null($lineIndex)) {
            $this->lineIndex = $lineIndex;
        }

        if (!is_null($lineString)) {
            $this->lineString = $lineString;
        }
    }

    /**
     * Updates the current value.
     *
     * This may be either a single, or multiple strings in an array.
     *
     * @param string|array $value
     */
    public function setValue($value): void
    {
        $this->value = $value;
    }

    /**
     * Returns the current value.
     *
     * This method will always return a singular value. If this was a
     * multi-value object, some decision will be made first on how to represent
     * it as a string.
     *
     * To get the correct multi-value version, use getParts.
     */
    public function getValue()
    {
        if (is_array($this->value)) {
            if (0 === count($this->value)) {
                return null;
            } elseif (1 === count($this->value) && !is_array($this->value[0])) {
                return $this->value[0];
            }

            return $this->getRawMimeDirValue();
        }

        return $this->value;
    }

    /**
     * Sets a multi-valued property.
     */
    public function setParts(array $parts): void
    {
        $this->value = $parts;
    }

    /**
     * Returns a multi-valued property.
     *
     * This method always returns an array, if there was only a single value,
     * it will still be wrapped in an array.
     */
    public function getParts(): array
    {
        if (is_null($this->value)) {
            return [];
        } elseif (is_array($this->value)) {
            return $this->value;
        }

        return [$this->value];
    }

    /**
     * Adds a new parameter.
     *
     * If a parameter with same name already existed, the values will be
     * combined.
     * If nameless parameter is added, we try to guess its name.
     *
     * @param string|array|null $value
     */
    public function add(?string $name, $value = null): void
    {
        $noName = false;
        if (null === $name) {
            $name = Parameter::guessParameterNameByValue($value);
            $noName = true;
        }

        if (isset($this->parameters[strtoupper($name)])) {
            $this->parameters[strtoupper($name)]->addValue($value);
        } else {
            $param = new Parameter($this->root, $name, $value);
            $param->noName = $noName;
            $this->parameters[$param->name] = $param;
        }
    }

    /**
     * Adds the parameters that a parser read, by their upper-case name (no
     * nameless parameter): their values are stored as they are, see
     * Parameter::fromParsedValue().
     *
     * @internal
     *
     * @param array<array-key, string|array<string>> $parameters a numeric name is an int key
     */
    public function addParsedParameters(Document $root, array $parameters): void
    {
        foreach ($parameters as $name => $value) {
            $parameter = Parameter::fromParsedValue($root, (string) $name, $value);
            $this->parameters[$parameter->name] = $parameter;
        }
    }

    /**
     * Returns an iterable list of children.
     */
    public function parameters(): array
    {
        return $this->parameters;
    }

    /**
     * Returns the type of value.
     *
     * This corresponds to the VALUE= parameter. Every property also has a
     * 'default' valueType.
     */
    abstract public function getValueType(): string;

    /**
     * Sets a raw value coming from a mimedir (iCalendar/vCard) file.
     *
     * This has been 'unfolded', so only 1 line will be passed. Unescaping is
     * not yet done, but parameters are not included.
     */
    abstract public function setRawMimeDirValue(string $val): void;

    /**
     * Returns a raw mime-dir representation of the value.
     */
    abstract public function getRawMimeDirValue(): string;

    /**
     * Turns the object back into a serialized blob.
     */
    public function serialize(): string
    {
        $str = $this->name;
        if (null !== $this->group) {
            $str = $this->group.'.'.$this->name;
        }

        foreach ($this->parameters() as $param) {
            $str .= ';'.$param->serialize();
        }

        // A value never starts a new line: MIME-dir has no generic escape for
        // a line break, and each class escapes or refuses the ones it allows.
        $str .= ':'.\str_replace(["\r", "\n"], '', $this->getRawMimeDirValue());

        $str = \preg_replace(
            '/(
                (?:^.)?         # 1 additional byte in first line because of missing single space (see next line)
                .{1,74}         # max 75 bytes per line (1 byte is used for a single space added after every CRLF)
                (?![\x80-\xbf]) # prevent splitting multibyte characters
            )/x',
            "$1\r\n ",
            $str
        );

        // remove single space after last CRLF
        return \substr((string) $str, 0, -1);
    }

    /**
     * Returns the value, in the format it should be encoded for JSON.
     *
     * This method must always return an array.
     */
    public function getJsonValue(): array
    {
        return $this->getParts();
    }

    /**
     * Sets the JSON value, as it would appear in a jCard or jCal object.
     *
     * The value must always be an array.
     */
    public function setJsonValue(array $value): void
    {
        $value = self::jsonWithoutNulls($value);
        if (1 === count($value)) {
            $this->setValue(reset($value));
        } else {
            $this->setValue($value);
        }
    }

    /**
     * A jCal / jCard value without nulls: a null is an empty value, as in the
     * text form, at any depth of its lists ([null]), or jsonSerialize() would
     * write it as null; a null part of an object (a recurrence rule) is a
     * part it does not have. Not with array_walk_recursive(), which leaves
     * the items as references, shared with any copy of the value.
     *
     * @internal for Parser\Json and the setJsonValue() overrides
     *
     * @return ($value is array ? array : mixed)
     */
    public static function jsonWithoutNulls(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map(self::jsonWithoutNulls(...), $value);
        }
        if ($value instanceof \stdClass) {
            $parts = new \stdClass();
            foreach ((array) $value as $key => $part) {
                if (null !== $part) {
                    $parts->{$key} = self::jsonWithoutNulls($part);
                }
            }

            return $parts;
        }

        return $value ?? '';
    }

    /**
     * This method returns an array, with the representation as it should be
     * encoded in JSON. This is used to create jCard or jCal documents.
     */
    #[\ReturnTypeWillChange]
    public function jsonSerialize(): array
    {
        $parameters = [];

        foreach ($this->parameters as $parameter) {
            // The group key holds the property group (see below): a
            // parameter of that name cannot be represented.
            if ('VALUE' === $parameter->name || 'GROUP' === $parameter->name) {
                continue;
            }
            $parameters[strtolower((string) $parameter->name)] = $parameter->jsonSerialize();
        }
        // In jCard, we need to encode the property-group as a separate 'group'
        // parameter. An empty group is not a group (RFC 6350 section 3.3):
        // Parser\Json refuses it, and a stored one must stay readable.
        if (null !== $this->group && '' !== $this->group) {
            $parameters['group'] = $this->group;
        }

        return array_merge(
            [
                strtolower((string) $this->name),
                (object) $parameters,
                strtolower($this->getValueType()),
            ],
            $this->getJsonValue()
        );
    }

    /**
     * Hydrate data from an XML subtree, as it would appear in a xCard or xCal
     * object.
     *
     * @throws InvalidDataException
     */
    public function setXmlValue(array $value): void
    {
        $this->setJsonValue($value);
    }

    /**
     * This method serializes the data into XML. This is used to create xCard or
     * xCal documents.
     *
     * @param Xml\Writer $writer XML writer
     */
    public function xmlSerialize(Xml\Writer $writer): void
    {
        $parameters = [];

        foreach ($this->parameters as $parameter) {
            if ('VALUE' === $parameter->name) {
                continue;
            }

            $parameters[] = $parameter;
        }

        $writer->startElement(strtolower((string) $this->name));

        if ([] !== $parameters) {
            $writer->startElement('parameters');

            foreach ($parameters as $parameter) {
                $writer->startElement(strtolower((string) $parameter->name));
                $writer->write($parameter);
                $writer->endElement();
            }

            $writer->endElement();
        }

        $this->xmlSerializeValue($writer);
        $writer->endElement();
    }

    /**
     * This method serializes only the value of a property. This is used to
     * create xCard or xCal documents.
     *
     * @param Xml\Writer $writer XML writer
     */
    protected function xmlSerializeValue(Xml\Writer $writer): void
    {
        $valueType = strtolower($this->getValueType());

        foreach ($this->getJsonValue() as $values) {
            foreach ((array) $values as $value) {
                $writer->writeElement($valueType, $value);
            }
        }
    }

    /**
     * Called when this object is being cast to a string.
     *
     * If the property only had a single value, you will get just that. In the
     * case the property had multiple values, the contents will be escaped and
     * combined with comma.
     */
    public function __toString(): string
    {
        return (string) $this->getValue();
    }

    /* ArrayAccess interface {{{ */

    /**
     * Checks if an array element exists.
     */
    #[\ReturnTypeWillChange]
    public function offsetExists($offset): bool
    {
        if (is_int($offset)) {
            return parent::offsetExists($offset);
        }

        $offset = strtoupper($offset);

        foreach ($this->parameters as $parameter) {
            if ($parameter->name == $offset) {
                return true;
            }
        }

        return false;
    }

    /**
     * Returns a parameter.
     *
     * If the parameter does not exist, null is returned.
     *
     * @param string|int $offset
     */
    #[\ReturnTypeWillChange]
    public function offsetGet($offset): ?Node
    {
        if (is_int($offset)) {
            return parent::offsetGet($offset);
        }
        $offset = strtoupper($offset);

        if (!isset($this->parameters[$offset])) {
            return null;
        }

        return $this->parameters[$offset];
    }

    /**
     * Creates a new parameter.
     *
     * @param string|int $offset
     */
    #[\ReturnTypeWillChange]
    public function offsetSet($offset, $value): void
    {
        if (is_int($offset)) {
            parent::offsetSet($offset, $value);

            // @codeCoverageIgnoreStart
            // This will never be reached, because an exception is always
            // thrown.
            return;
            // @codeCoverageIgnoreEnd
        }

        $param = new Parameter($this->root, $offset, $value);
        $this->parameters[$param->name] = $param;
    }

    /**
     * Removes one or more parameters with the specified name.
     *
     * @param string|int $offset
     */
    #[\ReturnTypeWillChange]
    public function offsetUnset($offset): void
    {
        if (is_int($offset)) {
            parent::offsetUnset($offset);

            // @codeCoverageIgnoreStart
            // This will never be reached, because an exception is always
            // thrown.
            return;
            // @codeCoverageIgnoreEnd
        }

        unset($this->parameters[strtoupper($offset)]);
    }

    /* }}} */

    protected function setRoot(?Component $root): void
    {
        parent::setRoot($root);
        foreach ($this->parameters as $parameter) {
            $parameter->setRoot($root);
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
        foreach ($this->parameters as $key => $child) {
            $this->parameters[$key] = clone $child;
            $this->parameters[$key]->parent = $this;
            $this->parameters[$key]->root = $this->root;
        }
    }

    /**
     * Returns the valid name of this property, or null if it has none.
     */
    private function repairedName(): ?string
    {
        // Uppercasing and converting underscores to dashes, then removing
        // every other invalid character.
        $newName = \preg_replace('/([^A-Z0-9-])/u', '', strtoupper(
            str_replace('_', '-', (string) $this->name)
        ));

        // An empty name cannot be written, and BEGIN / END would be read back
        // as a component boundary: these cannot be repaired.
        return in_array($newName, ['', 'BEGIN', 'END'], true) ? null : $newName;
    }

    /**
     * Under REPAIR, replaces a property of a component whose name is invalid
     * by one created for the valid name: the class of a property depends on
     * its name, and the parent files it under that name.
     *
     * Returns the node to validate, null if the repair failed, and the
     * messages of the repair. A name that needs no repair, or has none, is left
     * for validate() to report.
     *
     * @return array{0: ?Property, 1: array<int, array{level: int, message: string, node: Node}>}
     */
    public function repairName(int $options): array
    {
        [$node, $messages] = $this->nameReplacement($options);
        if (null !== $node && $node !== $this) {
            $parent = $this->parent;
            $parent->remove($this);
            $parent->add($node);
        }

        return [$node, $messages];
    }

    /**
     * What repairName() does, without changing the tree: the replacement is
     * returned, for the caller to put in place of this property. A component
     * replacing many of its children does it in one step, as removing them one
     * by one costs O(n²).
     *
     * @internal
     *
     * @return array{0: ?Property, 1: array<int, array{level: int, message: string, node: Node}>}
     */
    public function nameReplacement(int $options): array
    {
        if (!($options & self::REPAIR) || !$this->parent instanceof Component || preg_match('/^([A-Z0-9-]+)$/', (string) $this->name)) {
            return [$this, []];
        }
        $newName = $this->repairedName();
        if (null === $newName) {
            return [$this, []];
        }

        $message = 'The property name: '.$this->name.' contains invalid characters. Only A-Z, 0-9 and - are allowed';
        $valueType = isset($this->parameters['VALUE']) ? (string) $this->parameters['VALUE'] : null;
        $replacement = $this->root->createProperty($newName, null, null, $valueType, $this->lineIndex ?? null, $this->lineString ?? null);
        $replacement->group = $this->group;
        $replacement->parameters = $this->parameters;
        // A text value is written escaped, which a class that is not text
        // would keep: it gets the value itself. Such a class has no escape for
        // a line break, which serialize() drops: it is dropped here already,
        // so that the repaired tree is what gets stored.
        $rawValue = $this instanceof Property\Text && !$replacement instanceof Property\Text
            ? \str_replace(["\r", "\n"], '', (string) $this->getValue())
            : $this->getRawMimeDirValue();
        try {
            $replacement->setRawMimeDirValue($rawValue);
        } catch (InvalidDataException $e) {
            return [null, [
                ['level' => 1, 'message' => $message, 'node' => $this],
                [
                    'level' => 3,
                    'message' => 'The property '.$this->name.' cannot be repaired into '.$newName.': '.$e->getMessage(),
                    'node' => $this,
                ],
            ]];
        }

        return [$replacement, [['level' => 1, 'message' => $message, 'node' => $replacement]]];
    }

    /**
     * Validates the node for correctness.
     *
     * The following options are supported:
     *   - Node::REPAIR - If something is broken, and automatic repair may
     *                    be attempted.
     *
     * An array is returned with warnings.
     *
     * Every item in the array has the following properties:
     *    * level - (number between 1 and 3 with severity information)
     *    * message - (human readable message)
     *    * node - (reference to the offending node)
     */
    public function validate(int $options = 0): array
    {
        $warnings = [];

        // Checking if our value is UTF-8
        if (!StringUtil::isUTF8($this->getRawMimeDirValue())) {
            $oldValue = $this->getRawMimeDirValue();
            $level = 3;
            if ($options & self::REPAIR) {
                $newValue = StringUtil::convertToUTF8($oldValue);
                $this->setRawMimeDirValue($newValue);
                $level = 1;
            }

            if (preg_match('%([\x00-\x08\x0B-\x0C\x0E-\x1F\x7F])%', $oldValue, $matches)) {
                $message = 'Property contained a control character (0x'.bin2hex($matches[1]).')';
            } else {
                $message = 'Property is not valid UTF-8! '.$oldValue;
            }

            $warnings[] = [
                'level' => $level,
                'message' => $message,
                'node' => $this,
            ];
        }

        // Checking if the property name does not contain any invalid bytes.
        if (!preg_match('/^([A-Z0-9-]+)$/', (string) $this->name)) {
            $newName = $options & self::REPAIR ? $this->repairedName() : null;
            if (null !== $newName && $this->parent instanceof Component) {
                [$node, $messages] = $this->repairName($options);

                return array_merge($warnings, $messages, $node?->validate($options) ?? []);
            }
            $warnings[] = [
                'level' => null !== $newName ? 1 : 3,
                'message' => 'The property name: '.$this->name.' contains invalid characters. Only A-Z, 0-9 and - are allowed',
                'node' => $this,
            ];
            if (null !== $newName) {
                $this->name = $newName;
            }
        }

        if ('' === $this->group) {
            $warnings[] = [
                'level' => $options & self::REPAIR ? 1 : 3,
                'message' => 'The property '.$this->name.' has an empty group',
                'node' => $this,
            ];
            if ($options & self::REPAIR) {
                $this->group = null;
            }
        }

        // Checking that the VALUE parameter did not give the property a value
        // type it does not allow.
        if ($this->root instanceof Document && isset($this->root::$allowedPropertyClasses[$this->name])) {
            $allowed = false;
            foreach ($this->root::$allowedPropertyClasses[$this->name] as $class) {
                $allowed = $allowed || $this instanceof $class;
            }
            if (!$allowed) {
                $warnings[] = [
                    'level' => 3,
                    'message' => 'The value type '.$this->getValueType().' is not allowed for '.$this->name,
                    'node' => $this,
                ];
            }
        }

        if ($encoding = $this->offsetGet('ENCODING')) {
            if (Document::VCARD40 === $this->root->getDocumentType()) {
                $warnings[] = [
                    'level' => 3,
                    'message' => 'ENCODING parameter is not valid in vCard 4.',
                    'node' => $this,
                ];
            } else {
                /** @var Property $encoding */
                $encoding = (string) $encoding;

                $allowedEncoding = [];

                switch ($this->root->getDocumentType()) {
                    case Document::ICALENDAR20:
                        $allowedEncoding = ['8BIT', 'BASE64'];
                        break;
                    case Document::VCARD21:
                        $allowedEncoding = ['QUOTED-PRINTABLE', 'BASE64', '8BIT'];
                        break;
                    case Document::VCARD30:
                        $allowedEncoding = ['B'];
                        // Repair vCard30 that use BASE64 encoding
                        if ($options & self::REPAIR) {
                            if ('BASE64' === strtoupper($encoding)) {
                                $encoding = 'B';
                                $this['ENCODING'] = $encoding;
                                $warnings[] = [
                                    'level' => 1,
                                    'message' => 'ENCODING=BASE64 has been transformed to ENCODING=B.',
                                    'node' => $this,
                                ];
                            }
                        }
                        break;
                }
                if ($allowedEncoding && !in_array(strtoupper($encoding), $allowedEncoding, true)) {
                    $warnings[] = [
                        'level' => 3,
                        'message' => 'ENCODING='.strtoupper($encoding).' is not valid for this document type.',
                        'node' => $this,
                    ];
                }
            }
        }

        // Validating inner parameters
        $warningLists = [$warnings];
        foreach ($this->parameters as $param) {
            $warningLists[] = $param->validate($options);
        }
        $warnings = array_merge(...$warningLists);

        return $warnings;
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
        foreach ($this->parameters as $param) {
            $param->destroy();
        }
        $this->parameters = [];
    }
}
