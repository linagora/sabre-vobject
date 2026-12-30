<?php

namespace Sabre\VObject\Parser;

use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\Component\VCard;
use Sabre\VObject\Document;
use Sabre\VObject\EofException;
use Sabre\VObject\InvalidDataException;
use Sabre\VObject\Node;
use Sabre\VObject\Parameter;
use Sabre\VObject\ParseException;
use Sabre\VObject\Property;

/**
 * MimeDir parser.
 *
 * This class parses iCalendar 2.0 and vCard 2.1, 3.0 and 4.0 files. This
 * parser will return one of the following two objects from the parse method:
 *
 * Sabre\VObject\Component\VCalendar
 * Sabre\VObject\Component\VCard
 *
 * @copyright Copyright (C) fruux GmbH (https://fruux.com/)
 * @author Evert Pot (http://evertpot.com/)
 * @license http://sabre.io/license/ Modified BSD License
 */
class MimeDir extends Parser
{
    public const TOKEN_PROPNAME = 1;
    public const TOKEN_PROPVALUE = 2;
    public const TOKEN_PARAMNAME = 3;
    public const TOKEN_PARAMVALUE = 4;

    /**
     * The input stream. Null when the input was given as a string.
     *
     * @var resource|null
     */
    protected $input;

    /**
     * The input when it was given as a string, read from $position without
     * a stream: a string is what nearly every caller passes.
     */
    private ?string $data = null;

    /**
     * The offset in $data of the next physical line.
     */
    private int $position = 0;

    /**
     * The current line, unfolded, and the offsets in it where a continuation
     * line starts: the raw line is only rebuilt from them for a
     * quoted-printable value, see getRawLine().
     */
    private string $unfoldedLine = '';

    /**
     * @var list<int>
     */
    private array $folds = [];

    /**
     * The tokenizing regex of readProperty(), by OPTION_FORGIVING: built
     * once, so that PCRE finds it in its cache by the same string.
     *
     * @var array<int, string>
     */
    private static array $tokenRegex = [];

    /**
     * The characters of a property name, as the tokenizing regex reads them
     * case-insensitively.
     */
    private const NAME_CHARS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789-.';
    private const FORGIVING_NAME_CHARS = self::NAME_CHARS.'_/';

    /**
     * The characters of a parameter name, as the tokenizing regex reads them
     * case-insensitively.
     */
    private const PARAM_NAME_CHARS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789-';

    /**
     * Root component.
     */
    protected ?Document $root = null;

    /**
     * By default, all input will be assumed to be UTF-8.
     *
     * However, both iCalendar and vCard might be encoded using different
     * character sets. The character set is usually set in the mime-type.
     *
     * If this is the case, use setEncoding to specify that a different
     * encoding will be used. If this is set, the parser will automatically
     * convert all incoming data to UTF-8.
     */
    protected string $charset = 'UTF-8';

    /**
     * The list of character sets we support when decoding.
     *
     * This would be a const expression but for now we need to support PHP 5.5
     */
    protected static array $SUPPORTED_CHARSETS = [
        'UTF-8',
        'ISO-8859-1',
        'Windows-1252',
    ];

    /**
     * Parses an iCalendar or vCard file.
     *
     * Pass a stream or a string. If null is parsed, the existing buffer is
     * used.
     *
     * @param string|resource|null $input
     *
     * @throws ParseException
     */
    public function parse($input = null, int $options = 0): ?Document
    {
        $this->root = null;

        if (!\is_null($input)) {
            $this->setInput($input);
        }

        if (null === $this->data && !\is_resource($this->input)) {
            // Null was passed as input, but there was no existing input buffer
            // There is nothing to parse.
            throw new ParseException('No input provided to parse');
        }

        if (0 !== $options) {
            $this->options = $options;
        }

        $this->parseDocument();

        return $this->root;
    }

    /**
     * By default, all input will be assumed to be UTF-8.
     *
     * However, both iCalendar and vCard might be encoded using different
     * character sets. The character set is usually set in the mime-type.
     *
     * If this is the case, use setEncoding to specify that a different
     * encoding will be used. If this is set, the parser will automatically
     * convert all incoming data to UTF-8.
     */
    public function setCharset(string $charset): void
    {
        if (!in_array($charset, self::$SUPPORTED_CHARSETS, true)) {
            throw new \InvalidArgumentException('Unsupported encoding. (Supported encodings: '.implode(', ', self::$SUPPORTED_CHARSETS).')');
        }
        $this->charset = $charset;
    }

    /**
     * Sets the input buffer. Must be a string or stream.
     *
     * @param resource|string $input
     *
     * @return void
     */
    public function setInput($input)
    {
        // Resetting the parser
        $this->lineIndex = 0;
        $this->startLine = 0;

        if (is_string($input)) {
            // Read in place, see readLine().
            $this->data = $input;
            $this->position = 0;
            $this->input = null;
        } elseif (is_resource($input)) {
            $this->data = null;
            $this->input = $input;
        } else {
            throw new \InvalidArgumentException('This parser can only read from strings or streams.');
        }
    }

    /**
     * Parses an entire document.
     *
     * @throws EofException
     * @throws ParseException
     */
    protected function parseDocument(): void
    {
        $line = $this->readLine();

        // BOM is ZERO WIDTH NO-BREAK SPACE (U+FEFF).
        // It's 0xEF 0xBB 0xBF in UTF-8 hex.
        if (3 <= strlen((string) $line)
            && 0xEF === ord($line[0])
            && 0xBB === ord($line[1])
            && 0xBF === ord($line[2])) {
            $line = \substr((string) $line, 3);
        }

        $class = match (strtoupper((string) $line)) {
            'BEGIN:VCALENDAR' => VCalendar::$componentMap['VCALENDAR'],
            'BEGIN:VCARD' => VCard::$componentMap['VCARD'],
            default => throw new ParseException('This parser only supports VCARD and VCALENDAR files'),
        };

        $this->root = new $class([], false);
        if ($this->root instanceof VCard) {
            $this->findVCardVersion($this->root);
        }

        while (true) {
            // Reading until we hit END:
            try {
                $line = $this->readLine();
            } catch (EofException) {
                $line = 'END:'.$this->root->name;
            }
            if ('END:' === strtoupper(\substr((string) $line, 0, 4))) {
                break;
            }
            $result = $this->parseLine($line);
            if ($result) {
                $this->root->add($result);
            }
        }

        // The look-ahead only served to read the properties: from now on, the
        // type of the document comes from its VERSION property.
        if ($this->root instanceof VCard) {
            $this->root->forgetDocumentVersion();
        }

        $name = strtoupper(\substr((string) $line, 4));
        if ($name !== $this->root->name) {
            throw new ParseException('Invalid MimeDir file. expected: "END:'.$this->root->name.'" got: "END:'.$name.'"');
        }
    }

    /**
     * Gives a vCard its version when VERSION comes after other properties, as
     * RFC 2426 allows: these properties would otherwise be read for an unknown
     * version, and differently once serialize() has moved VERSION first.
     *
     * The input is left where it was. An input that cannot seek is read in
     * order.
     */
    private function findVCardVersion(VCard $vcard): void
    {
        // A line without a colon is read as an empty VERSION, and a colon in a
        // quoted parameter value does not start the value.
        $versionRegex = '/^(?:[^.:;"]+\.)?VERSION(?:;(?:[^":]|"[^"]*")*)?(?::(.*))?$/i';
        // No buffered line means the next one is empty, or the input ended.
        if (null !== $this->lineBuffer && 1 === preg_match($versionRegex, $this->lineBuffer)) {
            // VERSION comes first, as nearly always.
            return;
        }
        if (null !== $this->data) {
            $position = $this->position;
        } else {
            $position = ftell($this->input);
            if (false === $position || !stream_get_meta_data($this->input)['seekable']) {
                return;
            }
        }

        // A VERSION inside a nested component is not the version of the card.
        $depth = 0;
        foreach ($this->readUnfoldedLines($this->lineBuffer ?? '') as $line) {
            if ('' === $line) {
                // Empty lines are skipped, as readLine() does.
                continue;
            }
            $keyword = strtoupper(substr($line, 0, 6));
            if ('BEGIN:' === $keyword) {
                ++$depth;
            } elseif (str_starts_with($keyword, 'END:')) {
                if (0 === $depth) {
                    break;
                }
                --$depth;
            } elseif (0 === $depth && preg_match($versionRegex, $line, $matches)) {
                $vcard->setDocumentVersion($matches[1] ?? '');
                break;
            }
        }
        if (null !== $this->data) {
            $this->position = $position;
        } else {
            fseek($this->input, $position);
        }
    }

    /**
     * Yields the lines that follow in the input, joined with their
     * continuation lines, as readLine() reads them.
     *
     * @return \Generator<string>
     */
    private function readUnfoldedLines(string $line): \Generator
    {
        while (false !== ($next = $this->readPhysicalLine())) {
            $next = rtrim($next, "\r\n");
            if ('' !== $next && (' ' === $next[0] || "\t" === $next[0])) {
                $line .= substr($next, 1);
                continue;
            }
            yield $line;
            $line = $next;
        }
        yield $line;
    }

    /**
     * Reads the next physical line as fgets() does: with its line feed, or
     * false at the end of the input.
     */
    private function readPhysicalLine(): string|false
    {
        if (null === $this->data) {
            return fgets($this->input);
        }
        $length = \strlen($this->data);
        if ($this->position >= $length) {
            return false;
        }
        $end = strpos($this->data, "\n", $this->position);
        $end = false === $end ? $length : $end + 1;
        $line = substr($this->data, $this->position, $end - $this->position);
        $this->position = $end;

        return $line;
    }

    /**
     * Parses a line, and if it hits a component, it will also attempt to parse
     * the entire component.
     *
     * @param string $line Unfolded line
     *
     * @return Node|Property|false
     *
     * @throws EofException
     * @throws ParseException
     */
    protected function parseLine(string $line)
    {
        // Start of a new component
        if ('BEGIN:' === strtoupper(\substr($line, 0, 6))) {
            if (strtoupper(\substr($line, 6)) === $this->root->name) {
                throw new ParseException('Invalid MimeDir file. Unexpected component: "'.$line.'" in document type '.$this->root->name);
            }
            if ($this->componentDepth >= self::MAX_COMPONENT_DEPTH) {
                throw new ParseException('Invalid MimeDir file. Components are nested deeper than '.self::MAX_COMPONENT_DEPTH.' levels');
            }
            $component = $this->root->createComponent(\substr($line, 6), [], false);

            ++$this->componentDepth;
            try {
                while (true) {
                    // Reading until we hit END:
                    $line = $this->readLine();
                    if ('END:' === strtoupper(\substr((string) $line, 0, 4))) {
                        break;
                    }
                    $result = $this->parseLine($line);
                    if ($result) {
                        $component->add($result);
                    }
                }
            } finally {
                --$this->componentDepth;
            }

            $name = strtoupper(\substr((string) $line, 4));
            if ($name !== $component->name) {
                throw new ParseException('Invalid MimeDir file. expected: "END:'.$component->name.'" got: "END:'.$name.'"');
            }

            return $component;
        }
        // Property reader
        $property = $this->readProperty($line);
        if (!$property) {
            // Ignored line
            return false;
        }

        return $property;
    }

    /**
     * We need to look ahead 1 line every time to see if we need to 'unfold'
     * the next line.
     *
     * If that was not the case, we store it here.
     */
    protected ?string $lineBuffer = null;

    /**
     * How many components enclose the line being parsed, the root excluded.
     */
    private int $componentDepth = 0;

    /**
     * The real current line number.
     */
    protected int $lineIndex = 0;

    /**
     * In the case of unfolded lines, this property holds the line number for
     * the start of the line.
     */
    protected int $startLine = 0;

    /**
     * Contains a 'raw' representation of the current line: the continuation
     * lines are kept, after a line feed and a space.
     *
     * Only filled by getRawLine(), as only a quoted-printable value needs it.
     */
    protected string $rawLine;

    /**
     * Reads a single line from the buffer.
     *
     * This method strips any newlines and also takes care of unfolding.
     *
     * @throws EofException|ParseException
     */
    protected function readLine(): ?string
    {
        if (null !== $this->data) {
            return $this->readStringLine();
        }
        if (!\is_null($this->lineBuffer)) {
            $line = $this->lineBuffer;
            $this->lineBuffer = null;
        } else {
            do {
                $eof = \feof($this->input);

                $line = \fgets($this->input);

                if ($eof || (\feof($this->input) && false === $line)) {
                    throw new EofException('End of document reached prematurely');
                }
                if (false === $line) {
                    throw new ParseException('Error reading from input stream');
                }
                $line = \rtrim($line, "\r\n");
            } while ('' === $line); // Skipping empty lines
            ++$this->lineIndex;
        }

        $this->startLine = $this->lineIndex;
        $folds = [];

        // Looking ahead for folded lines.
        while (true) {
            $nextLine = \rtrim((string) \fgets($this->input), "\r\n");
            ++$this->lineIndex;
            if ('' === $nextLine) {
                break;
            }
            if ("\t" === $nextLine[0] || ' ' === $nextLine[0]) {
                $folds[] = \strlen($line);
                $line .= \substr($nextLine, 1);
            } else {
                $this->lineBuffer = $nextLine;
                break;
            }
        }
        $this->unfoldedLine = $line;
        $this->folds = $folds;

        return $line;
    }

    /**
     * readLine() for a string input: the same lines, read with strpos() from
     * $position instead of a stream.
     *
     * @throws EofException
     */
    private function readStringLine(): string
    {
        $data = (string) $this->data;
        $length = \strlen($data);
        $position = $this->position;

        if (!\is_null($this->lineBuffer)) {
            $line = $this->lineBuffer;
            $this->lineBuffer = null;
        } else {
            do {
                if ($position >= $length) {
                    $this->position = $position;
                    throw new EofException('End of document reached prematurely');
                }
                $end = \strpos($data, "\n", $position);
                if (false === $end) {
                    $end = $length;
                }
                // The line has no line feed: only carriage returns are left
                // to remove.
                $line = \rtrim(\substr($data, $position, $end - $position), "\r");
                $position = $end + 1;
            } while ('' === $line); // Skipping empty lines
            ++$this->lineIndex;
        }

        $this->startLine = $this->lineIndex;
        $folds = [];

        // Looking ahead for folded lines.
        while (true) {
            ++$this->lineIndex;
            if ($position >= $length) {
                break;
            }
            $end = \strpos($data, "\n", $position);
            if (false === $end) {
                $end = $length;
            }
            $first = $data[$position];
            if ("\t" === $first || ' ' === $first) {
                $folds[] = \strlen($line);
                $line .= \rtrim(\substr($data, $position + 1, $end - $position - 1), "\r");
                $position = $end + 1;
                continue;
            }
            $nextLine = \rtrim(\substr($data, $position, $end - $position), "\r");
            $position = $end + 1;
            if ('' !== $nextLine) {
                $this->lineBuffer = $nextLine;
            }
            break;
        }
        $this->position = $position;
        $this->unfoldedLine = $line;
        $this->folds = $folds;

        return $line;
    }

    /**
     * Returns the current line with its continuation lines kept, each after
     * a line feed and a space, and stores it in $rawLine.
     */
    protected function getRawLine(): string
    {
        $rawLine = '';
        $previous = 0;
        foreach ($this->folds as $fold) {
            $rawLine .= \substr($this->unfoldedLine, $previous, $fold - $previous)."\n ";
            $previous = $fold;
        }

        return $this->rawLine = $rawLine.\substr($this->unfoldedLine, $previous);
    }

    /**
     * Reads a property or component from a line.
     *
     * @return Property|false
     *
     * @throws ParseException|InvalidDataException
     */
    protected function readProperty(string $line)
    {
        $forgiving = $this->options & self::OPTION_FORGIVING;

        // Most lines have no parameter (UID:..., SUMMARY:...): the name runs
        // up to the first colon. The tokenizing regex reads them the same
        // way, the value being everything after that colon, as no line holds
        // a line feed.
        $nameLength = strspn($line, $forgiving ? self::FORGIVING_NAME_CHARS : self::NAME_CHARS);
        if (0 < $nameLength && ':' === ($line[$nameLength] ?? '') && !str_contains($line, "\n")) {
            $property = [
                'name' => strtoupper(\substr($line, 0, $nameLength)),
                'parameters' => [],
                'value' => \substr($line, $nameLength + 1),
            ];
        } else {
            $property = $this->scanProperty($line, $nameLength)
                ?? $this->tokenizeProperty($line, self::$tokenRegex[$forgiving] ??= self::buildTokenRegex($forgiving));
        }

        return $this->createPropertyFromTokens($line, $property);
    }

    /**
     * Reads a well-formed line with parameters (DTSTART;TZID=...:...,
     * ATTENDEE;CN=...;PARTSTAT=...:...) with string functions, as the
     * tokenizing regex would read it.
     *
     * Each step checks what the regex requires at that point. Any line that
     * the regex would read in another way (an empty or unterminated quoted
     * value, a value not followed by ; : or ,, a line feed, a parameter name
     * with another character...) gives null, and goes through
     * tokenizeProperty(): the regex skips the characters it cannot match,
     * and OPTION_IGNORE_INVALID_LINES and the error messages depend on it.
     *
     * @param int $nameLength the length of the property name at the start of
     *                        the line
     *
     * @return array{name: string, parameters: array<string, mixed>, value: string}|null
     */
    private function scanProperty(string $line, int $nameLength): ?array
    {
        // The regex: ^(?P<name> [...]+ ) (?=[;:])
        if (0 === $nameLength || ';' !== ($line[$nameLength] ?? '') || str_contains($line, "\n")) {
            return null;
        }

        $parameters = [];
        $pos = $nameLength;
        while (';' === ($line[$pos] ?? '')) {
            // ;(?P<paramName> [A-Z0-9\-]+) (?=[=;:])
            $length = strspn($line, self::PARAM_NAME_CHARS, $pos + 1);
            if (0 === $length) {
                return null;
            }
            $name = strtoupper(\substr($line, $pos + 1, $length));
            $pos += 1 + $length;
            $next = $line[$pos] ?? '';
            if ('=' !== $next && ';' !== $next && ':' !== $next) {
                return null;
            }
            $parameters[$name] ??= null;

            // (=|,)(?P<paramValue> [^";:,]* | "[^"]+" ) (?=[;:,])
            $values = [];
            $separator = '=';
            while ($separator === ($line[$pos] ?? '')) {
                ++$pos;
                if ('"' === ($line[$pos] ?? '')) {
                    $end = strpos($line, '"', $pos + 1);
                    if (false === $end || $end === $pos + 1) {
                        return null;
                    }
                    $value = \substr($line, $pos + 1, $end - $pos - 1);
                    $pos = $end + 1;
                } else {
                    $length = strcspn($line, '";:,', $pos);
                    $value = \substr($line, $pos, $length);
                    $pos += $length;
                }
                $next = $line[$pos] ?? '';
                if (';' !== $next && ':' !== $next && ',' !== $next) {
                    return null;
                }
                // unescapeParam() is only called for a value it changes: a
                // list may have many values.
                if (false !== strpbrk($value, "^\r")) {
                    $value = $this->unescapeParam($value);
                }
                if (',' !== $next && '=' === $separator) {
                    // A single value, as most parameters have.
                    if (null === $parameters[$name]) {
                        $parameters[$name] = $value;
                    } else {
                        self::addParameterValue($parameters, $name, $value, true);
                    }
                    break;
                }
                $values[] = $value;
                $separator = ',';
            }
            if ([] !== $values && null === $parameters[$name]) {
                $parameters[$name] = $values;
                continue;
            }
            // The values of a repeated parameter are added in place: copying
            // its list each time is quadratic.
            foreach ($values as $index => $value) {
                self::addParameterValue($parameters, $name, $value, 0 === $index);
            }
        }

        // (?<=:)(?P<propValue> .+)$: an empty value is read as ''.
        if (':' !== ($line[$pos] ?? '')) {
            return null;
        }

        return [
            'name' => strtoupper(\substr($line, 0, $nameLength)),
            'parameters' => $parameters,
            'value' => \substr($line, $pos + 1),
        ];
    }

    /**
     * Adds a value read from a line to its parameter.
     *
     * @param array<string, mixed> $parameters
     * @param bool                 $afterEquals whether the value follows an
     *                                          equal sign, rather than a comma
     */
    private static function addParameterValue(array &$parameters, string $name, string $value, bool $afterEquals): void
    {
        if (\is_null($parameters[$name])) {
            $parameters[$name] = $value;
        } elseif (is_array($parameters[$name])) {
            $parameters[$name][] = $value;
        } elseif ($afterEquals && $parameters[$name] === $value) {
            // When a repeated parameter (VALUE=DATE;VALUE=DATE) has
            // the same value as the current one, then we can leave
            // the current parameter as it is. The values of one list
            // (TYPE=a,a,b) are all kept.
        } else {
            $parameters[$name] = [
                $parameters[$name],
                $value,
            ];
        }
    }

    /**
     * The regex that reads the tokens of a line, see readTokens().
     */
    private static function buildTokenRegex(int $forgiving): string
    {
        if ($forgiving) {
            $propNameToken = 'A-Z0-9\-\._\\/';
        } else {
            $propNameToken = 'A-Z0-9\-\.';
        }

        $paramNameToken = 'A-Z0-9\-';
        $safeChar = '^";:,';
        $qSafeChar = '^"';

        // The regex skips what it cannot match. A run of safe characters that
        // no delimiter follows is not a value, and neither is any part of it,
        // except from its last character, which may be an equal sign before a
        // quoted value. Without the last alternative, each equal sign in the
        // run would read it again up to its end, which is quadratic. Without
        // a repeated group, as each repetition counts for the backtrack limit.
        $regex = "/
            ^(?P<name> [$propNameToken]+ ) (?=[;:])        # property name
            |
            (?<=:)(?P<propValue> .+)$                      # property value
            |
            ;(?P<paramName> [$paramNameToken]+) (?=[=;:])  # parameter name
            |
            (=|,)(?P<paramValue>                           # parameter value
                (?: [$safeChar]*+) |
                \"(?: [$qSafeChar]+)\"
            ) (?=[;:,])
            |
            (?:=|,)[$safeChar]*(?!\")(*SKIP)(*FAIL)        # not a value: see above
            /xi";

        return $regex;
    }

    /**
     * Reads the name, parameters and value of a line with the tokenizing
     * regex.
     *
     * @return array{name: ?string, parameters: array<string, mixed>, value: ?string}
     *
     * @throws ParseException
     */
    private function tokenizeProperty(string $line, string $regex): array
    {
        $property = [
            'name' => null,
            'parameters' => [],
            'value' => null,
        ];

        /*
         * Keep track on the last token we parsed in order to do
         * better error checking
         */
        $lastToken = null;

        $lastParam = null;

        /*
         * Looping through all the tokens.
         *
         * Note that we are looping through them in reverse order, because if a
         * sub-pattern matched, the subsequent named patterns will not show up
         * in the result.
         */
        foreach ($this->readTokens($regex, $line) as $match) {
            // Each group is a [string, offset] pair: see readTokens().
            if (isset($match['paramValue'])) {
                $paramValue = $match['paramValue'][0];
                if ($paramValue && '"' === $paramValue[0]) {
                    $value = \substr($paramValue, 1, -1);
                } else {
                    $value = $paramValue;
                }

                $value = $this->unescapeParam($value);

                if (\is_null($lastParam)) {
                    if ($this->options & self::OPTION_IGNORE_INVALID_LINES) {
                        // When the property can't be matched and the configuration
                        // option is set to ignore invalid lines, we ignore this line
                        // This can happen when servers provide faulty data as iCloud
                        //  frequently does with X-APPLE-STRUCTURED-LOCATION
                        $lastToken = self::TOKEN_PARAMVALUE;
                        continue;
                    }
                    throw new ParseException('Invalid Mimedir file. Line starting at '.$this->startLine.' did not follow iCalendar/vCard conventions');
                }

                if ('=' === $match[0][0][0] && self::TOKEN_PARAMNAME !== $lastToken) {
                    throw new ParseException('Invalid Mimedir file. Line starting at '.$this->startLine.': Missing parameter name for parameter value "'.$paramValue.'"');
                }

                self::addParameterValue($property['parameters'], $lastParam, $value, '=' === $match[0][0][0]);
                $lastToken = self::TOKEN_PARAMVALUE;
                continue;
            }
            if (isset($match['paramName'])) {
                $lastParam = strtoupper($match['paramName'][0]);
                $property['parameters'][$lastParam] ??= null;
                $lastToken = self::TOKEN_PARAMNAME;
                continue;
            }
            if (isset($match['propValue'])) {
                $property['value'] = $match['propValue'][0];
                $lastToken = self::TOKEN_PROPVALUE;
                continue;
            }
            if (isset($match['name']) && 0 < strlen($match['name'][0])) {
                $property['name'] = strtoupper($match['name'][0]);
                $lastToken = self::TOKEN_PROPNAME;
                continue;
            }

            // @codeCoverageIgnoreStart
            throw new \LogicException('This code should not be reachable');
            // @codeCoverageIgnoreEnd
        }

        return $property;
    }

    /**
     * Creates the property of a line from its name, parameters and value.
     *
     * @param array{name: ?string, parameters: array<string, mixed>, value: ?string} $property
     *
     * @return Property|false
     *
     * @throws ParseException|InvalidDataException
     */
    private function createPropertyFromTokens(string $line, array $property)
    {
        $property['value'] ??= '';
        if (!isset($property['name']) || 0 === strlen($property['name'])) {
            if ($this->options & self::OPTION_IGNORE_INVALID_LINES) {
                return false;
            }
            throw new ParseException('Invalid Mimedir file. Line starting at '.$this->startLine.' did not follow iCalendar/vCard conventions');
        }

        // A property named BEGIN or END would be serialized as a component
        // boundary, changing the structure of the document.
        $nameWithoutGroup = false !== ($i = strpos($property['name'], '.')) ? \substr($property['name'], $i + 1) : $property['name'];
        if ('' === $nameWithoutGroup) {
            if ($this->options & self::OPTION_IGNORE_INVALID_LINES) {
                return false;
            }
            throw new ParseException('Invalid Mimedir file. Line starting at '.$this->startLine.': the property name after the group is empty');
        }
        if ('BEGIN' === $nameWithoutGroup || 'END' === $nameWithoutGroup) {
            if ($this->options & self::OPTION_IGNORE_INVALID_LINES) {
                return false;
            }
            throw new ParseException('Invalid Mimedir file. Line starting at '.$this->startLine.': '.$nameWithoutGroup.' is not a valid property name');
        }

        // vCard 2.1 states that parameters may appear without a name, and only
        // a value. We can deduce the value based on its name.
        //
        // Our parser will get those as parameters without a value instead, so
        // we're filtering these parameters out first.
        $namedParameters = [];
        $namelessParameters = [];

        foreach ($property['parameters'] as $name => $value) {
            if (!\is_null($value)) {
                $namedParameters[$name] = $value;
            } else {
                $namelessParameters[] = $name;
            }
        }

        // Their name is guessed before the property is created, as a
        // nameless VALUE (";URL") selects the class and a nameless ENCODING
        // the decoding. They are merged with a named parameter of the same
        // name, a value it already has being skipped.
        $guessedNames = [];
        foreach ($namelessParameters as $namelessParameter) {
            $name = Parameter::guessParameterNameByValue($namelessParameter);
            if ('' === $name) {
                // Not a known value: a parameter with an empty value, as
                // serialize() writes it (NAME=) and as it is read back.
                $namedParameters[$namelessParameter] = '';
                continue;
            }
            $guessedNames[$name] ??= !isset($namedParameters[$name]);
            if (!isset($namedParameters[$name])) {
                $namedParameters[$name] = $namelessParameter;
            } elseif (!in_array($namelessParameter, (array) $namedParameters[$name], true)) {
                $namedParameters[$name] = array_merge((array) $namedParameters[$name], [$namelessParameter]);
            }
        }

        if (isset($namedParameters['VALUE']) && !is_string($namedParameters['VALUE'])) {
            throw new ParseException('Invalid Mimedir file. Line starting at '.$this->startLine.': the VALUE parameter must have a single value');
        }

        // The class is chosen from VALUE, then the parameters are stored as
        // they were read: every value went through unescapeParam(), which
        // dropped the carriage returns, and none is a PHP reference.
        $propObj = $this->root->createProperty($property['name'], null, [], $namedParameters['VALUE'] ?? null, $this->startLine, $line);
        $propObj->addParsedParameters($this->root, $namedParameters);

        foreach ($guessedNames as $name => $noName) {
            $propObj->parameters[$name]->noName = $noName;
        }

        if (isset($propObj['ENCODING']) && 'QUOTED-PRINTABLE' === strtoupper($propObj['ENCODING'])) {
            if ($propObj instanceof Property\Text && Document::VCARD21 === $this->root->getDocumentType()) {
                $propObj->setQuotedPrintableValue($this->extractQuotedPrintableValue());
            } else {
                // Only vCard 2.1 text values are written back
                // quoted-printable: the others keep their decoded value,
                // without the encoding, so that serialize() escapes it as
                // any other value.
                unset($propObj['ENCODING']);
                // A plain fold is not part of the value; "=" before a line
                // feed is a soft line break, removed by the decoder.
                $decoded = quoted_printable_decode((string) preg_replace('/(?<!=)\n/', '', $this->extractQuotedPrintableValue()));
                if ($propObj instanceof Property\Text || $propObj instanceof Property\Binary) {
                    $propObj->setRawMimeDirValue($decoded);
                } else {
                    // These classes store and write back their value as is,
                    // so a line break would start a new line in the stored
                    // text.
                    if (strpbrk($decoded, "\r\n")) {
                        throw new ParseException('Invalid Mimedir file. Line starting at '.$this->startLine.': the value of '.$propObj->name.' must not hold a line break');
                    }
                    $propObj->setRawMimeDirValue($decoded);
                }
            }
        } else {
            $charset = $this->charset;
            if (Document::VCARD21 === $this->root->getDocumentType() && isset($propObj['CHARSET'])) {
                // vCard 2.1 allows the character set to be specified per property.
                $charset = (string) $propObj['CHARSET'];
            }
            switch (strtolower($charset)) {
                case 'utf-8':
                    break;
                case 'windows-1252':
                case 'iso-8859-1':
                    $property['value'] = mb_convert_encoding($property['value'], 'UTF-8', $charset);
                    break;
                default:
                    throw new ParseException('Unsupported CHARSET: '.$propObj['CHARSET']);
            }
            if (!$propObj instanceof Property\Text && !$propObj instanceof Property\Binary) {
                // These classes store and write back their value as is.
                $property['value'] = str_replace("\r", '', $property['value']);
            }
            $propObj->setRawMimeDirValue($property['value']);
        }

        return $propObj;
    }

    /**
     * Yields the tokens of a line one at a time: a list of all of them costs
     * hundreds of bytes per token, and a parameter value can be a single comma.
     *
     * No alternative of the regex matches an empty string, so the offset always
     * moves. An offset keeps the whole line as the subject, for ^ and (?<=:).
     *
     * Each match is yielded as preg_match returns it with PREG_OFFSET_CAPTURE:
     * every group is a [string, offset] pair, ['', -1] when it did not match,
     * and the trailing unmatched groups are left out. Copying out the strings
     * cost a closure call per group of every token.
     *
     * @return \Generator<array<int|string, array{string, int}>>
     */
    private function readTokens(string $regex, string $line): \Generator
    {
        $offset = 0;
        while (1 === preg_match($regex, $line, $match, PREG_OFFSET_CAPTURE, $offset)) {
            $offset = $match[0][1] + strlen($match[0][0]);

            yield $match;
        }
    }

    /**
     * Unescapes a property value.
     *
     * vCard 2.1 says:
     *   * Semi-colons must be escaped in some property values, specifically
     *     ADR, ORG and N.
     *   * Semi-colons must be escaped in parameter values, because semicolons
     *     are also use to separate values.
     *   * No mention of escaping backslashes with another backslash.
     *   * newlines are not escaped either, instead QUOTED-PRINTABLE is used to
     *     span values over more than 1 line.
     *
     * vCard 3.0 says:
     *   * (rfc2425) Backslashes, newlines (\n or \N) and comma's must be
     *     escaped, all the time.
     *   * Commas are used for delimiters in multiple values
     *   * (rfc2426) Adds to this that the semicolon MUST also be escaped,
     *     as in some properties semicolon is used for separators.
     *   * Properties using semi-colons: N, ADR, GEO, ORG
     *   * Both ADR and N's individual parts may be broken up further with a
     *     comma.
     *   * Properties using commas: NICKNAME, CATEGORIES
     *
     * vCard 4.0 (rfc6350) says:
     *   * Commas must be escaped.
     *   * Semi-colons may be escaped, an unescaped semicolon _may_ be a
     *     delimiter, depending on the property.
     *   * Backslashes must be escaped
     *   * Newlines must be escaped as either \N or \n.
     *   * Some compound properties may contain multiple parts themselves, so a
     *     comma within a semicolon delimited property may also be unescaped
     *     to denote multiple parts _within_ the compound property.
     *   * Text-properties using semi-colons: N, ADR, ORG, CLIENTPIDMAP.
     *   * Text-properties using commas: NICKNAME, RELATED, CATEGORIES, PID.
     *
     * Even though the spec says that commas must always be escaped, the
     * example for GEO in Section 6.5.2 seems to violate this.
     *
     * iCalendar 2.0 (rfc5545) says:
     *   * Commas or semicolons may be used as delimiters, depending on the
     *     property.
     *   * Commas, semi-colons, backslashes, newline (\N or \n) are always
     *     escaped, unless they are delimiters.
     *   * Colons shall not be escaped.
     *   * Commas can be considered the 'default delimiter' and is described as
     *     the delimiter in cases where the order of the multiple values is
     *     insignificant.
     *   * Semi-colons are described as the delimiter for 'structured values'.
     *     They are specifically used in Semi-colons are used as a delimiter in
     *     REQUEST-STATUS, RRULE, GEO and EXRULE. EXRULE is deprecated, however.
     *
     * Now for the parameters
     *
     * If delimiter is not set (empty string) this method will just return a string.
     * If it's a comma or a semicolon the string will be split on those
     * characters, and always return an array.
     *
     * @return string|string[]
     */
    public static function unescapeValue(string $input, string $delimiter = ';')
    {
        if ('' !== $delimiter && ',' !== $delimiter && ';' !== $delimiter) {
            return self::unescapeValueSlowly($input, $delimiter);
        }
        // strpos() runs memchr(), unlike strcspn() or strpbrk(). Most values
        // have no backslash and no delimiter.
        $backslash = strpos($input, '\\');
        $split = '' === $delimiter ? false : strpos($input, $delimiter);
        if (false === $backslash && false === $split) {
            return $delimiter ? [$input] : $input;
        }

        // Read left to right, as the regex of unescapeValueSlowly() does: an
        // escaped backslash followed by "n" is a backslash then "n". A
        // backslash before any other character stays.
        $values = [];
        $value = '';
        $start = 0;
        while (true) {
            if (false !== $split && (false === $backslash || $split < $backslash)) {
                $values[] = $value.substr($input, $start, $split - $start);
                $value = '';
                $start = $split + 1;
                $split = strpos($input, $delimiter, $start);
                continue;
            }
            if (false === $backslash) {
                break;
            }
            $value .= substr($input, $start, $backslash - $start);
            $next = $input[$backslash + 1] ?? '';
            switch ($next) {
                case '\\':
                case ';':
                case ',':
                    $value .= $next;
                    $start = $backslash + 2;
                    break;
                case 'n':
                case 'N':
                    $value .= "\n";
                    $start = $backslash + 2;
                    break;
                default:
                    $value .= '\\';
                    $start = $backslash + 1;
            }
            if (false !== $split && $split < $start) {
                // The delimiter was escaped.
                $split = strpos($input, $delimiter, $start);
            }
            $backslash = strpos($input, '\\', $start);
        }
        $value .= substr($input, $start);
        if (!$delimiter) {
            return $value;
        }
        $values[] = $value;

        return $values;
    }

    /**
     * unescapeValue() for any delimiter.
     *
     * @return string|string[]
     */
    private static function unescapeValueSlowly(string $input, string $delimiter)
    {
        $regex = '#  (?: (\\\\ (?: \\\\ | N | n | ; | , ) )';
        if ($delimiter) {
            $regex .= ' | ('.$delimiter.')';
        }
        $regex .= ') #x';

        $matches = preg_split($regex, $input, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);

        $resultArray = [];
        $result = '';

        foreach ($matches as $match) {
            switch ($match) {
                case '\\\\':
                    $result .= '\\';
                    break;
                case '\N':
                case '\n':
                    $result .= "\n";
                    break;
                case '\;':
                    $result .= ';';
                    break;
                case '\,':
                    $result .= ',';
                    break;
                case $delimiter:
                    $resultArray[] = $result;
                    $result = '';
                    break;
                default:
                    $result .= $match;
                    break;
            }
        }

        $resultArray[] = $result;

        return $delimiter ? $resultArray : $result;
    }

    /**
     * Unescapes a parameter value.
     *
     * vCard 2.1:
     *   * Does not mention a mechanism for this. In addition, double quotes
     *     are never used to wrap values.
     *   * This means that parameters can simply not contain colons or
     *     semicolons.
     *
     * vCard 3.0 (rfc2425, rfc2426):
     *   * Parameters _may_ be surrounded by double quotes.
     *   * If this is not the case, semicolon, colon and comma may simply not
     *     occur (the comma used for multiple parameter values though).
     *   * If it is surrounded by double-quotes, it may simply not contain
     *     double-quotes.
     *   * This means that a parameter can in no case encode double-quotes, or
     *     newlines.
     *
     * vCard 4.0 (rfc6350)
     *   * Behavior seems to be identical to vCard 3.0
     *
     * iCalendar 2.0 (rfc5545)
     *   * Behavior seems to be identical to vCard 3.0
     *
     * Parameter escaping mechanism (rfc6868) :
     *   * This rfc describes a new way to escape parameter values.
     *   * New-line is encoded as ^n
     *   * ^ is encoded as ^^.
     *   * " is encoded as ^'
     */
    private function unescapeParam(string $input): string
    {
        // Almost no value has an escape or a carriage return.
        if (false === strpbrk($input, "^\r")) {
            return $input;
        }

        // The property class is chosen from these values, before the
        // Parameter is created: a bare carriage return is dropped here too,
        // so that the class matches the value that is stored.
        //
        // strtr() goes left to right and does not rescan what it wrote, so
        // "^^n" gives "^n", and a ^ before any other character stays.
        return strtr(str_replace("\r", '', $input), ['^^' => '^', '^n' => "\n", "^'" => '"']);
    }

    /**
     * Gets the full quoted printable value.
     *
     * We need a special method for this, because newlines have both a meaning
     * in vCards, and in QuotedPrintable.
     *
     * This method does not do any decoding.
     *
     * @throws EofException
     * @throws ParseException
     */
    private function extractQuotedPrintableValue(): string
    {
        // We need to parse the raw line again to get the start of the value.
        //
        // We are basically looking for the first colon (:), but we need to
        // skip over the parameters first, as they may contain one.
        $regex = '/^
            (?: [^:])+ # Anything but a colon
            (?: "[^"]")* # A parameter in double quotes
            : # start of the value we really care about
            (.*)$
        /xs';

        if (!preg_match($regex, $this->getRawLine(), $matches)) {
            throw new ParseException('Invalid Mimedir file. Line starting at '.$this->startLine.': could not read the quoted-printable value');
        }

        $value = $matches[1];
        // Removing the first whitespace character from every line. Kind of
        // like unfolding, but we keep the newline.
        $value = str_replace("\n ", "\n", $value);

        // Microsoft's products don't always correctly fold lines, they may be
        // missing a whitespace. So if 'forgiving' is turned on, we will take
        // those as well.
        if ($this->options & self::OPTION_FORGIVING) {
            while (str_ends_with($value, '=') && null !== $this->lineBuffer) {
                // Reading the line
                $this->readLine();
                // Grabbing the raw form
                $value .= "\n".$this->getRawLine();
            }
        }

        return $value;
    }
}
