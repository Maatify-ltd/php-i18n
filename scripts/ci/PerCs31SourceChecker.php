<?php

declare(strict_types=1);

/** Repository-owned checks for PER Coding Style 3.1 requirements absent from @PER-CS3x0. */
final class PerCs31SourceChecker
{
    /** @return list<string> */
    public static function violations(string $source, string $file): array
    {
        /** @var list<array{int, string, int}|string> $tokens */
        $tokens = token_get_all($source);
        $tokenLines = [];
        $tokenEndLines = [];
        $pipeColumns = [];
        $pipeToken = defined('T_PIPE') ? (int) constant('T_PIPE') : null;
        $currentLine = 1;
        $currentColumn = 0;
        foreach ($tokens as $index => $token) {
            $text = is_array($token) ? $token[1] : $token;
            if ($pipeToken !== null && self::isToken($token, $pipeToken)) {
                $pipeColumns[$index] = $currentColumn;
            }
            $lastNewline = strrpos($text, "\n");
            $tokenLines[] = $currentLine;
            $currentLine += substr_count($text, "\n");
            $tokenEndLines[] = $currentLine;
            $currentColumn = $lastNewline === false
                ? $currentColumn + strlen($text)
                : strlen($text) - $lastNewline - 1;
        }
        $errors = [];
        $lines = explode("\n", $source);
        $caseColons = [];
        $wrappedArrows = [];
        $forPipeBaseLines = [];

        foreach ($tokens as $index => $token) {
            $id = is_array($token) ? $token[0] : null;
            $line = $tokenLines[$index];

            if ($pipeColumns !== [] && $id === T_FN) {
                $arrow = self::wrappedArrowOperator($tokens, $tokenLines, $index);
                if ($arrow !== null) {
                    $wrappedArrows[$arrow] = true;
                }
            }

            if ($pipeToken !== null && $pipeColumns !== [] && $id === T_FOR) {
                foreach (self::topLevelForPipes($tokens, $index, $pipeToken) as $pipe) {
                    $forPipeBaseLines[$pipe] = $line;
                }
            }

            if (isset($pipeColumns[$index])) {
                array_push($errors, ...self::checkPipe(
                    $tokens,
                    $tokenLines,
                    $tokenEndLines,
                    $lines,
                    $caseColons,
                    $wrappedArrows,
                    $index,
                    $pipeColumns[$index],
                    $forPipeBaseLines[$index] ?? null,
                    $file,
                ));
            }

            if ($token === '[' && trim($lines[$line - 1] ?? '') === '['
                && self::startsArrayDeclaration($tokens, $index)) {
                $errors[] = self::location($file, $line) . ' multiline array opening bracket must not be on its own line';
            }

            if ($id === T_ENUM) {
                $end = self::findDeclarationEnd($tokens, $index);
                if ($end !== null) {
                    for ($inner = $index + 1; $inner < $end; $inner++) {
                        $item = $tokens[$inner];
                        if (is_array($item) && $item[0] === T_PROTECTED
                            && self::isToken(self::nextSignificant($tokens, $inner + 1), T_CONST)) {
                            $errors[] = self::location($file, $item[2]) . ' non-public enum constants must be private';
                        }
                    }
                }
            }

            if ($id === T_CASE || $id === T_DEFAULT) {
                $colon = self::findCaseColon($tokens, $index + 1);
                if ($colon !== null) {
                    $caseColons[$colon] = true;
                    $next = self::nextIndex($tokens, $colon + 1);
                    if ($next !== null && $tokens[$next] === '{') {
                        $errors[] = self::location($file, $line) . ' case bodies must not be wrapped in braces';
                    }
                    if ($id === T_CASE && $next !== null && $tokenLines[$colon] > $line) {
                        $firstExpr = self::nextIndex($tokens, $index + 1);
                        $lastExpr = self::previousIndex($tokens, $colon - 1);
                        if ($firstExpr === null || $lastExpr === null
                            || $tokens[$firstExpr] !== '(' || $tokenLines[$firstExpr] !== $line
                            || $tokens[$lastExpr] !== ')' || $tokenLines[$lastExpr] !== $tokenLines[$colon]
                            || trim($lines[$tokenLines[$colon] - 1] ?? '') !== '):') {
                            $errors[] = self::location($file, $line) . ' multiline case conditions must be wrapped in parentheses';
                        }
                    }
                    $caseEnd = self::findCaseEnd($tokens, $colon + 1);
                    $caseIsEmpty = $caseEnd !== null
                        && self::nextIndex($tokens, $colon + 1) === $caseEnd;
                    if ($caseEnd !== null && !$caseIsEmpty
                        && !self::caseEndsWithTerminator($tokens, $colon + 1, $caseEnd)
                        && !self::hasMarkedFallThrough($tokens, $colon + 1, $caseEnd)) {
                        $errors[] = self::location($file, $line) . ' every non-empty case must end with a terminating statement';
                    }
                }
            }

            if ($id === T_ATTRIBUTE && self::previousIsNew($tokens, $index)) {
                array_push($errors, ...self::checkAnonymousClassAttributes($source, $tokens, $tokenLines, $index, $file));
            }

            if ($id === T_FUNCTION && self::isClosure($tokens, $index)) {
                $body = self::findClosureBody($tokens, $index);
                if ($body !== null && self::nextSignificant($tokens, $body + 1) === '}') {
                    $close = self::nextIndex($tokens, $body + 1);
                    if ($close !== null && $tokenLines[$body] !== $tokenLines[$close]) {
                        $errors[] = self::location($file, $tokenLines[$body]) . ' empty closure braces must be on one line';
                    }
                }
            }
        }

        array_push($errors, ...self::checkMultilineLists($source, $tokens, $tokenLines, $tokenEndLines, $file));

        return $errors;
    }

    /**
     * Check spacing and require the right operand on the operator's line.
     * A pipe whose left operand ends on an earlier line must be the first
     * non-whitespace token on its line, indented four spaces beyond the
     * reference line's leading spaces.
     *
     * @param list<array{int, string, int}|string> $tokens
     * @param list<int> $tokenLines One-based start line by token index.
     * @param list<int> $tokenEndLines One-based end line by token index, including newlines within the token.
     * @param list<string> $lines Source text indexed by line number minus one.
     * @param array<int, true> $caseColons
     * @param array<int, true> $wrappedArrows
     * @param int $operator Zero-based index of the pipe token.
     * @param int $column Zero-based byte offset of the pipe within its line.
     * @param int|null $forBaseLine One-based for-header line for a top-level pipe, overriding the inferred reference.
     * @return list<string> Diagnostics for this operator, empty when it complies.
     */
    private static function checkPipe(
        array $tokens,
        array $tokenLines,
        array $tokenEndLines,
        array $lines,
        array $caseColons,
        array $wrappedArrows,
        int $operator,
        int $column,
        ?int $forBaseLine,
        string $file,
    ): array {
        $line = $tokenLines[$operator];
        $location = self::location($file, $line);
        $errors = [];

        $before = $tokens[$operator - 1] ?? null;
        $after = $tokens[$operator + 1] ?? null;
        if (!self::isToken($before, T_WHITESPACE) || !str_ends_with($before[1], ' ')
            || !self::isToken($after, T_WHITESPACE) || !str_starts_with($after[1], ' ')) {
            $errors[] = $location . ' the pipe operator must have a space before and after it';
        }

        $left = self::previousIndex($tokens, $operator - 1);
        $right = self::nextIndex($tokens, $operator + 1);
        if ($right !== null && $tokenLines[$right] > $line) {
            $errors[] = $location . ' a split pipe operator must share the continuation line with its right operand';
        }

        if ($left === null || $tokenEndLines[$left] === $line) {
            return $errors;
        }

        $indentation = strspn($lines[$line - 1], " \t");
        if ($column !== $indentation) {
            $errors[] = $location . ' a split pipe operator must start its continuation line';
            return $errors;
        }

        $baseLine = $forBaseLine ?? self::pipeBaseLine($tokens, $tokenLines, $lines, $caseColons, $wrappedArrows, $operator);
        $baseIndentation = strspn($lines[$baseLine - 1], ' ');
        if (substr($lines[$line - 1], 0, $column) !== str_repeat(' ', $baseIndentation + 4)) {
            $errors[] = $location . ' a split pipe operator must be indented once from its statement';
        }

        return $errors;
    }

    /**
     * The three for expressions share the for statement's indentation, even
     * after a semicolon or comma. Nested expressions keep their own context.
     *
     * @param list<array{int, string, int}|string> $tokens
     * @return list<int>
     */
    private static function topLevelForPipes(array $tokens, int $for, int $pipeToken): array
    {
        $open = self::nextIndex($tokens, $for + 1);
        if ($open === null || $tokens[$open] !== '(') {
            return [];
        }

        $pipes = [];
        $depth = 0;
        for ($index = $open + 1; $index < count($tokens); $index++) {
            $token = $tokens[$index];
            if ($depth === 0) {
                if ($token === ')') {
                    break;
                }
                if (self::isToken($token, $pipeToken)) {
                    $pipes[] = $index;
                }
            }
            if (in_array($token, ['(', '[', '{'], true)
                || (is_array($token) && in_array($token[0], [T_ATTRIBUTE, T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
                $depth++;
            } elseif (in_array($token, [')', ']', '}'], true)) {
                $depth--;
            }
        }

        return $pipes;
    }

    /**
     * A wrapped arrow expression shares its continuation indentation with
     * the following pipe. Array keys and match arm arrows are boundaries.
     *
     * @param list<array{int, string, int}|string> $tokens
     * @param list<int> $tokenLines
     */
    private static function wrappedArrowOperator(array $tokens, array $tokenLines, int $function): ?int
    {
        $open = self::nextIndex($tokens, $function + 1);
        if ($open !== null && self::isAmpersand($tokens[$open])) {
            $open = self::nextIndex($tokens, $open + 1);
        }
        if ($open === null || $tokens[$open] !== '(') {
            return null;
        }

        $close = self::matchingParen($tokens, $open);
        if ($close === null) {
            return null;
        }

        for ($index = self::nextIndex($tokens, $close + 1); $index !== null;
            $index = self::nextIndex($tokens, $index + 1)) {
            $token = $tokens[$index];
            if (self::isToken($token, T_DOUBLE_ARROW)) {
                return $tokenLines[$index] > $tokenLines[$close] ? $index : null;
            }
            if (in_array($token, [';', ',', '{', '}'], true)) {
                return null;
            }
        }

        return null;
    }

    /**
     * Find the one-based indentation reference for a split pipe by scanning
     * backward across earlier stages and balanced groups in the left operand.
     * At the outer depth, statement and list-item boundaries end the scan.
     * An enclosing control-condition parenthesis uses its keyword's line.
     * Source indentation can also distinguish a preceding block from a
     * braced expression in the same chain.
     *
     * @param list<array{int, string, int}|string> $tokens
     * @param list<int> $tokenLines One-based start line by token index.
     * @param list<string> $lines Source text indexed by line number minus one.
     * @param array<int, true> $caseColons Switch-label colon indices that end the scan at the outer depth.
     * @param array<int, true> $wrappedArrows Wrapped fn arrow indices that keep the chain in the same context.
     *                                      Other double arrows end the scan at the outer depth.
     */
    private static function pipeBaseLine(
        array $tokens,
        array $tokenLines,
        array $lines,
        array $caseColons,
        array $wrappedArrows,
        int $operator,
    ): int {
        $first = $operator;
        $depth = 0;
        for ($index = self::previousIndex($tokens, $operator - 1); $index !== null;
            $index = self::previousIndex($tokens, $index - 1)) {
            $token = $tokens[$index];
            $id = is_array($token) ? $token[0] : null;

            if ($depth === 0 && (in_array($token, [';', ','], true) || isset($caseColons[$index])
                || in_array($id, [T_OPEN_TAG, T_OPEN_TAG_WITH_ECHO], true)
                || ($id === T_DOUBLE_ARROW && !isset($wrappedArrows[$index])))) {
                break;
            }

            if (in_array($token, [')', ']', '}'], true)) {
                // A preceding block can end without a semicolon. A pipe
                // after a balanced brace expression is still part of its chain.
                if ($token === '}' && $depth === 0 && $first !== $operator
                    && $tokenLines[$first] > $tokenLines[$index]
                    && (!is_array($tokens[$first]) || $tokens[$first][1] !== '|>')
                    && strspn($lines[$tokenLines[$first] - 1], ' ')
                        <= strspn($lines[$tokenLines[$index] - 1], ' ')) {
                    break;
                }
                $depth++;
            } elseif (in_array($token, ['(', '[', '{'], true)
                || in_array($id, [T_ATTRIBUTE, T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true)) {
                if ($depth === 0) {
                    $control = $token === '(' ? self::previousIndex($tokens, $index - 1) : null;
                    if (
                        $control !== null
                        && is_array($tokens[$control])
                        && in_array(
                            $tokens[$control][0],
                            [T_IF, T_ELSEIF, T_WHILE, T_FOREACH, T_SWITCH, T_CASE, T_MATCH],
                            true,
                        )
                    ) {
                        return $tokenLines[$control];
                    }
                    break;
                }
                $depth--;
            }

            $first = $index;
        }

        return $tokenLines[$first];
    }

    /** @param list<array{int, string, int}|string> $tokens
     *  @param list<int> $tokenLines
     *  @param list<int> $tokenEndLines
     *  @return list<string>
     */
    private static function checkMultilineLists(string $source, array $tokens, array $tokenLines, array $tokenEndLines, string $file): array
    {
        $errors = [];
        foreach ($tokens as $open => $token) {
            if ($token !== '(') {
                continue;
            }

            $context = self::listContext($tokens, $open);
            if ($context === null) {
                continue;
            }

            $close = self::matchingParen($tokens, $open);
            if ($close === null) {
                continue;
            }

            $items = self::callArguments($tokens, $open, $close);
            if ($items === []) {
                continue;
            }

            $openLine = $tokenLines[$open];
            if (!self::isMultilineList($items, $context, $openLine, $tokenLines, $tokenEndLines, $close)) {
                continue;
            }

            $firstStart = $items[0][0];
            if ($tokenLines[$firstStart] <= $openLine) {
                $errors[] = self::location($file, $tokenLines[$firstStart]) . ' first item in a multiline list must start on the next line';
            }
            $expectedIndent = self::lineIndent($source, $openLine) . '    ';
            $firstLine = $tokenLines[$firstStart];
            if (self::lineIndent($source, $firstLine) !== $expectedIndent) {
                $errors[] = self::location($file, $firstLine) . ' multiline list items must be indented once';
            }

            $previousEndLine = $tokenEndLines[$items[0][1]];
            foreach (array_slice($items, 1) as [$start, $end]) {
                $startLine = $tokenLines[$start];
                if ($startLine <= $previousEndLine) {
                    $errors[] = self::location($file, $startLine) . ' multiline lists must keep one item per line';
                }
                if ($startLine > $previousEndLine && self::lineIndent($source, $startLine) !== $expectedIndent) {
                    $errors[] = self::location($file, $startLine) . ' multiline list items must be indented once';
                }
                $previousEndLine = $tokenEndLines[$end];
            }

            $lastToken = self::previousIndex($tokens, $close - 1);
            if ($lastToken === null || $tokens[$lastToken] !== ',') {
                $errors[] = self::location($file, $tokenLines[$close]) . ' multiline lists must have a trailing comma';
            }

            if (in_array($context, ['declaration-parameters', 'closure-parameters', 'closure-use'], true)) {
                $lastItem = $items[array_key_last($items)] ?? null;
                $lastItemLine = $lastItem === null ? null : $tokenEndLines[$lastItem[1]];
                if ($lastItemLine !== null && $tokenLines[$close] <= $lastItemLine) {
                    $errors[] = self::location($file, $tokenLines[$close]) . ' multiline list closing parenthesis must be on its own line';
                }

                $endingClose = $close;
                if ($context === 'closure-parameters') {
                    $useOpen = self::closureUseOpen($tokens, $close);
                    if ($useOpen !== null) {
                        $useClose = self::matchingParen($tokens, $useOpen);
                        if ($useClose !== null) {
                            $useItems = self::callArguments($tokens, $useOpen, $useClose);
                            if ($useItems !== [] && self::isMultilineList(
                                $useItems,
                                'closure-use',
                                $tokenLines[$useOpen],
                                $tokenLines,
                                $tokenEndLines,
                                $useClose,
                            )) {
                                $endingClose = $useClose;
                            }
                            $body = self::nextBodyBrace($tokens, $useClose + 1);
                        } else {
                            $body = self::nextBodyBrace($tokens, $close + 1);
                        }
                    } else {
                        $body = self::nextBodyBrace($tokens, $close + 1);
                    }
                } else {
                    $body = self::nextBodyBrace($tokens, $close + 1);
                }

                if ($body !== null && ($tokenLines[$body] !== $tokenLines[$endingClose]
                    || self::lineIndent($source, $tokenLines[$endingClose]) !== self::lineIndent($source, $openLine))) {
                    $errors[] = self::location($file, $tokenLines[$endingClose]) . ' multiline declaration or closure list must close with the opening brace on the same line';
                }
            }
        }
        return $errors;
    }

    /** @param list<array{int, string, int}|string> $tokens */
    private static function listContext(array $tokens, int $open): ?string
    {
        $previous = self::previousIndex($tokens, $open - 1);
        if ($previous === null) {
            return null;
        }

        if (self::isToken($tokens[$previous], T_USE)) {
            return 'closure-use';
        }

        if (self::isToken($tokens[$previous], T_FN)
            || (self::isAmpersand($tokens[$previous])
                && self::isToken(self::previousSignificant($tokens, $previous - 1), T_FN))) {
            return 'arrow-parameters';
        }

        if (self::isToken($tokens[$previous], T_FUNCTION)
            || (self::isAmpersand($tokens[$previous])
                && self::isToken(self::previousSignificant($tokens, $previous - 1), T_FUNCTION))) {
            return 'closure-parameters';
        }

        $function = $previous;
        if (self::isAmpersand($tokens[$function])) {
            $function = self::previousIndex($tokens, $function - 1) ?? -1;
        }
        if (self::isToken($tokens[$function], T_STRING)) {
            $beforeName = self::previousIndex($tokens, $function - 1);
            if ($beforeName !== null && self::isAmpersand($tokens[$beforeName])) {
                $beforeName = self::previousIndex($tokens, $beforeName - 1);
            }
            if ($beforeName !== null && self::isToken($tokens[$beforeName], T_FUNCTION)) {
                return 'declaration-parameters';
            }
        }

        return self::isCallParenthesis($tokens, $open) ? 'call' : null;
    }

    /** @param array{int, string, int}|string $token */
    private static function isAmpersand(mixed $token): bool
    {
        return $token === '&' || (is_array($token) && in_array($token[0], [T_AMPERSAND_FOLLOWED_BY_VAR_OR_VARARG, T_AMPERSAND_NOT_FOLLOWED_BY_VAR_OR_VARARG], true));
    }

    /** @param list<array{int, string, int}|string> $tokens */
    private static function previousSignificant(array $tokens, int $index): mixed
    {
        $index = self::previousIndex($tokens, $index);
        return $index === null ? null : $tokens[$index];
    }

    /**
     * @param list<array{int, int}> $items
     * @param list<int> $tokenLines
     * @param list<int> $tokenEndLines
     */
    private static function isMultilineList(array $items, string $context, int $openLine, array $tokenLines, array $tokenEndLines, int $close): bool
    {
        if (count($items) === 1 && $context === 'call') {
            return $tokenLines[$items[0][0]] > $openLine
                && $tokenEndLines[$items[0][1]] === $tokenLines[$items[0][0]];
        }

        if ($tokenLines[$items[0][0]] > $openLine) {
            return true;
        }

        $previousEndLine = $tokenEndLines[$items[0][1]];
        foreach (array_slice($items, 1) as [$start, $end]) {
            if ($tokenLines[$start] > $previousEndLine) {
                return true;
            }
            $previousEndLine = $tokenEndLines[$end];
        }

        return $tokenLines[$close] > $previousEndLine;
    }

    /** @param list<array{int, string, int}|string> $tokens */
    private static function closureUseOpen(array $tokens, int $close): ?int
    {
        $index = self::nextIndex($tokens, $close + 1);
        if ($index !== null && self::isToken($tokens[$index], T_USE)) {
            $open = self::nextIndex($tokens, $index + 1);
            return $open !== null && $tokens[$open] === '(' ? $open : null;
        }
        return null;
    }

    /** @param list<array{int, string, int}|string> $tokens */
    private static function nextBodyBrace(array $tokens, int $index): ?int
    {
        for (; $index < count($tokens); $index++) {
            if ($tokens[$index] === '{') {
                return $index;
            }
            if ($tokens[$index] === ';' || $tokens[$index] === '=>' || $tokens[$index] === '}') {
                return null;
            }
        }
        return null;
    }

    /** @param list<array{int, string, int}|string> $tokens */
    private static function isCallParenthesis(array $tokens, int $open): bool
    {
        $previous = self::previousIndex($tokens, $open - 1);
        if ($previous === null) {
            return false;
        }
        $token = $tokens[$previous];
        if (in_array($token, [')', ']', '}'], true)) {
            return true;
        }
        if (!is_array($token) || !in_array($token[0], [T_VARIABLE, T_STRING, T_CLASS, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE], true)) {
            return false;
        }
        return true;
    }

    /** @param list<array{int, string, int}|string> $tokens */
    private static function matchingParen(array $tokens, int $open): ?int
    {
        $stack = [')'];
        $pairs = ['(' => ')', '[' => ']', '{' => '}'];
        for ($index = $open + 1; $index < count($tokens); $index++) {
            $token = $tokens[$index];
            if (is_array($token)) {
                if ($token[0] === T_ATTRIBUTE) {
                    $stack[] = ']';
                }
                continue;
            }
            if (isset($pairs[$token])) {
                $stack[] = $pairs[$token];
            } elseif (in_array($token, [')', ']', '}'], true)) {
                if (array_pop($stack) !== $token) {
                    return null;
                }
                if ($stack === []) {
                    return $index;
                }
            }
        }
        return null;
    }

    /** @param list<array{int, string, int}|string> $tokens
     *  @return list<array{int, int}>
     */
    private static function callArguments(array $tokens, int $open, int $close): array
    {
        $arguments = [];
        $start = self::nextIndex($tokens, $open + 1);
        if ($start === null || $start >= $close) {
            return [];
        }
        $depth = 0;
        for ($index = $open + 1; $index < $close; $index++) {
            $token = $tokens[$index];
            if (is_array($token) && $token[0] === T_ATTRIBUTE) {
                $depth++;
            } elseif (!is_array($token)) {
                if (in_array($token, ['(', '[', '{'], true)) {
                    $depth++;
                } elseif (in_array($token, [')', ']', '}'], true)) {
                    $depth--;
                } elseif ($token === ',' && $depth === 0) {
                    $end = self::previousIndex($tokens, $index - 1);
                    if ($end !== null && $start !== null && $end >= $start) {
                        $arguments[] = [$start, $end];
                    }
                    $start = self::nextIndex($tokens, $index + 1);
                }
            }
        }
        $end = self::previousIndex($tokens, $close - 1);
        if ($end !== null && $start !== null && $end >= $start && $tokens[$end] !== ',') {
            $arguments[] = [$start, $end];
        }
        return $arguments;
    }

    /**
     * @param list<array{int, string, int}|string> $tokens
     * @param list<int> $tokenLines
     * @return list<string>
     */
    private static function checkAnonymousClassAttributes(string $source, array $tokens, array $tokenLines, int $attribute, string $file): array
    {
        $errors = [];
        $new = self::previousIndex($tokens, $attribute - 1);
        if ($new === null) {
            return [];
        }

        $newLine = $tokenLines[$new];
        $attributeLine = $tokenLines[$attribute];
        $expectedIndent = self::lineIndent($source, $newLine) . '    ';
        if ($attributeLine !== $newLine + 1 || self::lineIndent($source, $attributeLine) !== $expectedIndent) {
            $errors[] = self::location($file, $attributeLine) . ' anonymous-class attributes must start on the next line, indented once';
        }

        $current = $attribute;
        $lastAttributeLine = $attributeLine;
        while (true) {
            $end = self::findAttributeEnd($tokens, $current);
            if ($end === null) {
                return $errors;
            }
            $lastAttributeLine = $tokenLines[$end];
            $following = self::nextIndex($tokens, $end + 1);
            if ($following === null) {
                return $errors;
            }

            if (self::isToken($tokens[$following], T_ATTRIBUTE)) {
                $nextAttributeLine = $tokenLines[$following];
                if ($nextAttributeLine !== $lastAttributeLine + 1
                    || self::lineIndent($source, $nextAttributeLine) !== $expectedIndent) {
                    $errors[] = self::location($file, $nextAttributeLine) . ' consecutive anonymous-class attributes must be adjacent and equally indented';
                }
                $current = $following;
                continue;
            }

            if (!self::isToken($tokens[$following], T_CLASS)
                || $tokenLines[$following] !== $lastAttributeLine + 1
                || self::lineIndent($source, $tokenLines[$following]) !== $expectedIndent) {
                $errors[] = self::location($file, $tokenLines[$following]) . ' anonymous-class declaration must start on the next line at the attribute indentation';
            }
            return $errors;
        }
    }

    /** @param list<array{int, string, int}|string> $tokens */
    private static function findAttributeEnd(array $tokens, int $index): ?int
    {
        $depth = 1;
        for ($index++; $index < count($tokens); $index++) {
            $token = $tokens[$index];
            if ($token === '[') {
                $depth++;
            } elseif ($token === ']') {
                $depth--;
                if ($depth === 0) {
                    return $index;
                }
            }
        }
        return null;
    }

    private static function lineIndent(string $source, int $line): string
    {
        $text = explode("\n", $source)[$line - 1] ?? '';
        return substr($text, 0, strlen($text) - strlen(ltrim($text, " \t")));
    }

    /** @param list<array{int, string, int}|string> $tokens */
    private static function startsArrayDeclaration(array $tokens, int $index): bool
    {
        $previous = self::previousIndex($tokens, $index - 1);
        if ($previous === null) {
            return true;
        }
        $token = $tokens[$previous];
        if (!is_array($token)) {
            return !in_array($token, [')', ']', '}'], true);
        }

        // Tokens that can terminate an expression immediately before postfix indexing.
        return !in_array($token[0], [
            T_VARIABLE,
            T_STRING,
            T_LNUMBER,
            T_DNUMBER,
            T_CONSTANT_ENCAPSED_STRING,
            T_LINE,
            T_FILE,
            T_DIR,
            T_CLASS_C,
            T_TRAIT_C,
            T_METHOD_C,
            T_FUNC_C,
            T_NS_C,
            T_STRING_VARNAME,
            T_INC,
            T_DEC,
        ], true);
    }

    /** @param list<array{int, string, int}|string> $tokens */
    private static function caseEndsWithTerminator(array $tokens, int $start, int $end): bool
    {
        $terminators = [T_BREAK, T_RETURN, T_THROW, T_CONTINUE, T_EXIT, T_GOTO];
        $depth = 0;
        $statementStart = null;
        $lastStatementStart = null;
        for ($index = $start; $index < $end; $index++) {
            $token = $tokens[$index];
            if (is_array($token) && in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            if ($depth === 0 && $statementStart === null) {
                $statementStart = $index;
            }
            if (!is_array($token)) {
                if (in_array($token, ['{', '(', '['], true)) {
                    $depth++;
                } elseif (in_array($token, ['}', ')', ']'], true)) {
                    $depth--;
                    if ($token === '}' && $depth === 0) {
                        $statementStart = null;
                    }
                } elseif ($token === ';' && $depth === 0) {
                    $lastStatementStart = $statementStart;
                    $statementStart = null;
                }
                continue;
            }
        }
        return $lastStatementStart !== null
            && is_array($tokens[$lastStatementStart])
            && in_array($tokens[$lastStatementStart][0], $terminators, true);
    }

    /** @param list<array{int, string, int}|string> $tokens */
    private static function hasMarkedFallThrough(array $tokens, int $start, int $end): bool
    {
        if (!self::isToken($tokens[$end] ?? null, T_CASE)
            && !self::isToken($tokens[$end] ?? null, T_DEFAULT)) {
            return false;
        }

        for ($index = $end - 1; $index >= $start; $index--) {
            $token = $tokens[$index];
            if (self::isToken($token, T_WHITESPACE)) {
                continue;
            }

            if (!is_array($token) || !in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                return false;
            }

            return self::isClearFallThroughComment($token[1]);
        }

        return false;
    }

    private static function isClearFallThroughComment(string $comment): bool
    {
        $content = preg_replace('/^\\s*(?:\\/\\/|#|\\/\\*+)|\\*\\/\\s*$/m', ' ', $comment) ?? $comment;
        $content = preg_replace('/^\\s*\\*\\s?/m', ' ', $content) ?? $content;
        $normalized = strtolower($content);
        $normalized = preg_replace('/[^a-z0-9]+/', ' ', $normalized) ?? $normalized;
        $normalized = trim(preg_replace('/\\s+/', ' ', $normalized) ?? $normalized);

        $fallThrough = '(?:fall through|falls through|falling through)';
        $marker = '(?:no break|' . $fallThrough . ')';
        $nonDeliberate = '(?:accidental(?:ly)?|unintended|unintentional(?:ly)?|bug|error|mistake)';
        $negativeLead = '(?:never|avoid|prevent|do not|does not|should not|must not|will not|don t|doesn t|shouldn t|mustn t|not)';
        $uncertainty = '(?:maybe|may|might|could|possibly|perhaps)';
        $negativePatterns = [
            '/\\bno\\s+' . $fallThrough . '\\b/',
            '/\\b(?:(?:a|an|the)\\s+)?' . $nonDeliberate . '\\s+' . $marker . '\\b/',
            '/\\b' . $marker . '\\s+(?:(?:is|was|would be)\\s+)?(?:an?\\s+)?'
                . $nonDeliberate . '\\b/',
            '/\\b' . $marker . '\\s+by\\s+(?:mistake|accident)\\b/',
            '/\\b' . $marker . '\\s+(?:(?:is|was)\\s+)?not\\s+'
                . '(?:intentional|deliberate|intended|allowed|desired)\\b/',
            '/\\b' . $negativeLead . '(?:\\s+\\w+){0,2}\\s+' . $marker . '\\b/',
            '/\\b' . $marker . '\\s+(?:(?:is|was|would be)\\s+)?(?:never|not)\\b/',
            '/\\b' . $marker . '\\s+(?:(?:should|must|do|does|will)\\s+)?(?:not|never)\\b/',
            '/\\b' . $marker . '\\s+(?:(?:should|must|will)\\s+)?(?:be\\s+)?(?:avoided|prevented)\\b/',
            '/\\b' . $uncertainty . '(?:\\s+\\w+){0,2}\\s+' . $marker . '\\b/',
            '/\\b' . $marker . '(?:\\s+\\w+){0,3}\\s+' . $uncertainty . '\\b/',
        ];
        foreach ($negativePatterns as $negativePattern) {
            if (preg_match($negativePattern, $normalized) === 1) {
                return false;
            }
        }

        if (preg_match('/\\bno break\\b/', $normalized) === 1) {
            return true;
        }

        $qualifier = '(?:intentional|intentionally|deliberate|deliberately)';
        $clearFallThrough = '/\\b(?:' . $qualifier . '\\s+)?' . $fallThrough
            . '(?:\\s+(?:' . $qualifier . '|on purpose|by design))?\\b/';

        return preg_match($clearFallThrough, $normalized) === 1;
    }

    /** @param list<array{int, string, int}|string> $tokens */
    private static function nextIndex(array $tokens, int $index): ?int
    {
        for (; $index < count($tokens); $index++) {
            if (is_array($tokens[$index]) && in_array($tokens[$index][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            return $index;
        }
        return null;
    }

    /** @param list<array{int, string, int}|string> $tokens */
    private static function previousIndex(array $tokens, int $index): ?int
    {
        for (; $index >= 0; $index--) {
            if (is_array($tokens[$index]) && in_array($tokens[$index][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            return $index;
        }
        return null;
    }

    /** @param list<array{int, string, int}|string> $tokens */
    private static function nextSignificant(array $tokens, int $index): mixed
    {
        $index = self::nextIndex($tokens, $index);
        return $index === null ? null : $tokens[$index];
    }

    private static function isToken(mixed $token, int $id): bool
    {
        return is_array($token) && $token[0] === $id;
    }

    private static function location(string $file, int $line): string
    {
        return $file . ':' . $line . ':';
    }

    /** @param list<array{int, string, int}|string> $tokens */
    private static function findDeclarationEnd(array $tokens, int $index): ?int
    {
        $depth = 0;
        $opened = false;
        for (; $index < count($tokens); $index++) {
            if ($tokens[$index] === '{') {
                $depth++;
                $opened = true;
            } elseif ($tokens[$index] === '}') {
                $depth--;
                if ($opened && $depth === 0) {
                    return $index;
                }
            }
        }
        return null;
    }

    /** @param list<array{int, string, int}|string> $tokens */
    private static function findCaseColon(array $tokens, int $index): ?int
    {
        $depth = 0;
        for (; $index < count($tokens); $index++) {
            $token = $tokens[$index];
            if (is_array($token)) {
                continue;
            }
            if (in_array($token, ['(', '[', '{'], true)) {
                $depth++;
            } elseif (in_array($token, [')', ']', '}'], true)) {
                $depth--;
            } elseif ($token === ':' && $depth === 0) {
                return $index;
            } elseif (in_array($token, ['=', ';'], true) && $depth === 0) {
                return null;
            }
        }
        return null;
    }

    /** @param list<array{int, string, int}|string> $tokens */
    private static function findCaseEnd(array $tokens, int $index): ?int
    {
        $depth = 0;
        for (; $index < count($tokens); $index++) {
            $token = $tokens[$index];
            if (is_array($token) && in_array($token[0], [T_CASE, T_DEFAULT], true) && $depth === 0) {
                return $index;
            }
            if (!is_array($token)) {
                if (in_array($token, ['{', '(', '['], true)) {
                    $depth++;
                } elseif (in_array($token, ['}', ')', ']'], true)) {
                    if ($token === '}' && $depth === 0) {
                        return $index;
                    }
                    $depth--;
                }
            }
        }
        return null;
    }

    /** @param list<array{int, string, int}|string> $tokens */
    private static function previousIsNew(array $tokens, int $index): bool
    {
        $previous = self::previousIndex($tokens, $index - 1);
        return $previous !== null && self::isToken($tokens[$previous], T_NEW);
    }

    /** @param list<array{int, string, int}|string> $tokens */
    private static function isClosure(array $tokens, int $index): bool
    {
        $next = self::nextIndex($tokens, $index + 1);
        return $next !== null && ($tokens[$next] === '(' || $tokens[$next] === '&');
    }

    /** @param list<array{int, string, int}|string> $tokens */
    private static function findClosureBody(array $tokens, int $index): ?int
    {
        for ($index++; $index < count($tokens); $index++) {
            if ($tokens[$index] === '{') {
                return $index;
            }
            if ($tokens[$index] === ';' || $tokens[$index] === '=>' || $tokens[$index] === '}') {
                return null;
            }
        }
        return null;
    }
}
