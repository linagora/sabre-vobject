<?php

namespace Sabre\VObject\Parser;

use Sabre\VObject\Document;

/**
 * Abstract parser.
 *
 * This class serves as a base-class for the different parsers.
 *
 * @copyright Copyright (C) fruux GmbH (https://fruux.com/)
 * @author Evert Pot (http://evertpot.com/)
 * @license http://sabre.io/license/ Modified BSD License
 */
abstract class Parser
{
    /**
     * Turning on this option makes the parser more forgiving.
     *
     * In the case of the MimeDir parser, this means that the parser will
     * accept slashes and underscores in property names, and it will also
     * attempt to fix Microsoft vCard 2.1's broken line folding.
     */
    public const OPTION_FORGIVING = 1;

    /**
     * If this option is turned on, any lines we cannot parse will be ignored
     * by the reader.
     */
    public const OPTION_IGNORE_INVALID_LINES = 2;

    /**
     * How deep components may nest below the root component.
     *
     * Real iCalendar objects nest 2 levels at most (VEVENT > VALARM,
     * VTIMEZONE > STANDARD), and vCards do not nest. The parsers refuse
     * deeper input: such a tree recurses without limit while parsing, cloning
     * or validating, and can no longer be serialized with json_encode().
     * Trees built in code are not checked.
     */
    public const MAX_COMPONENT_DEPTH = 16;

    /**
     * Creates the parser.
     *
     * Optionally, it's possible to parse the input stream here.
     *
     * @param int $options any parser options (OPTION constants)
     */
    public function __construct($input = null, protected int $options = 0)
    {
        if (!is_null($input)) {
            $this->setInput($input);
        }
    }

    /**
     * This method starts the parsing process.
     *
     * If the input was not supplied during construction, it's possible to pass
     * it here instead.
     *
     * If either input or options are not supplied, the defaults will be used.
     *
     * @param resource|string|array|null $input
     */
    abstract public function parse($input = null, int $options = 0): ?Document;

    /**
     * Sets the input data.
     *
     * @param resource|string|array $input
     */
    abstract public function setInput($input);
}
