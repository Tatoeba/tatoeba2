<?php

namespace App\I18n;

use RuntimeException;

/**
 * Parses the Plural-Forms header in PO files.
 */
class PluralFormsParser {

    /**
     * Operators used in formulas
     *
     * @var string
     */
    protected $_operators;

    /**
     * Initializes attributes.
     */
    public function __construct() {
        $this->_operators = [
            '(' => ['prec' => 0, 'func' => null],
            ')' => ['prec' => 0, 'func' => null],
            '%' => ['prec' => 2, 'func' => fn ($a, $b) => "$a % $b"],
            '<' => ['prec' => 5, 'func' => fn ($a, $b) => "$a < $b"],
            '>' => ['prec' => 5, 'func' => fn ($a, $b) => "$a > $b"],
            '<=' => ['prec' => 5, 'func' => fn ($a, $b) => "$a <= $b"],
            '>=' => ['prec' => 5, 'func' => fn ($a, $b) => "$a >= $b"],
            '==' => ['prec' => 6, 'func' => fn ($a, $b) => "$a == $b"],
            '!=' => ['prec' => 6, 'func' => fn ($a, $b) => "$a != $b"],
            '&&' => ['prec' => 10, 'func' => fn ($a, $b) => "$a && $b"],
            '||' => ['prec' => 11, 'func' => fn ($a, $b) => "$a || $b"],
            ':' => ['prec' => 12, 'func' => null],
            '?' => [
                'prec' => 12,
                'nargs' => 3,
                'func' => fn ($a, $b, $c) => "$a ? $b : $c",
            ],
        ];

        // Make the array regex-friendly. We want to have '<=' before '<'
        // and the like for the regex in _tokenize()
        uksort($this->_operators, fn ($a, $b) => strlen($b) - strlen($a));
    }

    /**
     * Tokenizes a plural formula.
     *
     * @param string $expr A plural formula.
     * @return array The plural formula tokenized.
     */
    protected function _tokenize(string $expr): array {
        $ops = implode('|', array_map('preg_quote', array_keys($this->_operators)));
        preg_match_all("/ *($ops|n|[0-9]+|[^ ]+) */", $expr, $matches);
        return $matches[1];
    }

    /**
     * Extracts the plural formula from Plural-Forms header.
     *
     * @param string $header A Plural-Forms header, without the "Plural-Forms:" prefix.
     * @return string The plural formula.
     */
    protected function _extractPluralExpr(string $header): string {
        $parts = explode(';', $header);
        if (!isset($parts[1])) {
            throw new RuntimeException(sprintf(
                "Syntax error in the Plural-Forms header '%s' of the translation file.",
                $header
            ));
        }
        $pluralFormula = $parts[1];

        $parts = explode('=', $pluralFormula, 2);
        if (!isset($parts[1])) {
            throw new RuntimeException(sprintf(
                "Syntax error in the Plural-Forms header '%s' of the translation file.",
                $header
            ));
        }
        return $parts[1];
    }

    /**
     * Converts a tokenized expression from infix to postfix form
     * using the shunting yard algorithm.
     *
     * @param array $tokens Tokenized expression.
     * @return array Postfixed expression.
     */
    protected function _infixToPostfix(array $tokens): array {
        $stack = [];
        $postfix = [];
        foreach ($tokens as $token) {
            if ($token == ')') {
                while ($stack && end($stack) != '(') {
                    array_push($postfix, array_pop($stack));
                }
                array_pop($stack);
            } elseif (isset($this->_operators[$token])) {
                while ($stack && end($stack) != '(' && $token != '('
                    && $this->_operators[end($stack)]['prec'] < $this->_operators[$token]['prec']) {
                    array_push($postfix, array_pop($stack));
                }
                array_push($stack, $token);
            } else {
                array_push($postfix, $token);
            }
        }
        while ($stack) {
            array_push($postfix, array_pop($stack));
        }
        return $postfix;
    }

    /**
     * Parses a PO/MO file Plural-Forms header.
     * Returns a parsed formula that can be given to PluralForms::getPlural().
     *
     * @param string $header The header contents, without the "Plural-Forms:" prefix.
     * @return array A parsed plural formula.
     * @throws RuntimeException If $header is malformed.
     */
    public function parse(string $header): array {
        $expr = $this->_extractPluralExpr($header);
        $tokens = $this->_tokenize($expr);
        return $this->_infixToPostfix($tokens);
    }

    /**
     * Executes an operator function. The function takes its parameters on
     * the stack and returns the result on the stack.
     *
     * @param string $op The operator.
     * @param array $stack The context stack.
     * @return void
     */
    protected function _callOperator($op, &$stack): void {
        $nargs = $this->_operators[$op]['nargs'] ?? 2;
        if (count($stack) < $nargs) {
            throw new RuntimeException(sprintf(
                "Syntax error in plural formula of the translation file header near the use of '%s'.",
                $op
            ));
        }

        $args = [];
        $opPrec = $this->_operators[$op]['prec'];
        for ($i = 1; $i <= $nargs; $i++) {
            list($arg, $prec) = array_pop($stack);
            $isNestedTernary = $prec == 12 && $opPrec == 12;
            if ($prec > $opPrec || $isNestedTernary) {
                $arg = "($arg)";
            }
            $args[] = $arg;
        }

        $result = $this->_operators[$op]['func'](...array_reverse($args));

        array_push($stack, [$result, $opPrec]);
    }

    /**
     * Converts a parsed plural formula into PHP expression.
     *
     * @param array $postfix A plural formula as returned by PluralFormsParser::parse().
     * @param string $pluralVariableName Name of the n variable in PHP expression.
     * @return string PHP expression.
     * @throws RuntimeException If $postfix has a syntax error.
     */
    public function formulaAsPHPExpr(array $postfix, string $pluralVariableName): string {
        $stack = [];
        $stackPrec = [];
        foreach ($postfix as $token) {
            if (isset($this->_operators[$token])) {
                if (is_callable($this->_operators[$token]['func'])) {
                    $this->_callOperator($token, $stack);
                }
            } else {
                if ($token == 'n') {
                    $result = '$' . $pluralVariableName;
                } else {
                    $result = $token;
                }
                array_push($stack, [$result, 0]);
            }
        }
        if (count($stack) != 1) {
            throw new RuntimeException('Syntax error in plural formula of the translation file header.');
        }
        return $stack[0][0];
    }
}
