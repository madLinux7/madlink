<?php

declare(strict_types=1);

namespace App\Theming\Review;

use Illuminate\Support\Facades\Blade;
use PhpParser\Node;
use PhpParser\ParserFactory;
use RuntimeException;

/** A conservative AST capability allowlist; never evaluates candidate code. */
final class PhpPresentationPolicy
{
    private const array FUNCTIONS = [
        'e',
        'nl2br',
        'count',
        'min',
        'max',
        'abs',
        'round',
        'floor',
        'ceil',
        'number_format',
        'strlen',
        'mb_strlen',
        'strtolower',
        'strtoupper',
        'trim',
        'str_replace',
        'preg_replace_callback',
        'is_array',
        'is_string',
        'in_array',
        'array_key_exists',
        'array_diff_key',
        'get_defined_vars',
    ];

    private const array COMPONENTS = [
        'verified-badge',
        'social-icons',
        'support-button',
        'link-button',
        'link-tile',
        'link-tile-top',
        'sticky-header',
        'page-background',
        'qr-code',
        'legal-sheet',
    ];

    public function check(string $source, string $slug): void
    {
        if (str_contains($source, '<?')) {
            throw new RuntimeException('Use checked Blade directives instead of raw PHP tags.');
        }
        if (preg_match('/\$__|get_defined_vars|\$GLOBALS|\$_[A-Z]/', $source)) {
            throw new RuntimeException('Theme cannot access compiler state or globals.');
        }
        $source = preg_replace_callback(
            '/<\/?x-([a-zA-Z0-9_.:-]+)\b((?:[^>\'"]|"[^"]*"|\'[^\']*\')*)\/?\s*>/s',
            function (array $match) use ($slug): string {
                if (! in_array(
                    $match[1],
                    ['legal.footer', 'theme.page-background', 'theme.qr-code', 'theme.legal-sheet'],
                    true,
                )) {
                    throw new RuntimeException('Unsupported Blade component: '.$match[1]);
                }
                $attributes = rtrim(trim($match[2]), '/');
                $offset = 0;
                while ($offset < strlen($attributes)) {
                    if (
                        preg_match(
                            '~\\G\\s*(:?[a-zA-Z][a-zA-Z0-9_-]*)(?:\\s*=\\s*([\'"])(.*?)\\2)?(?:\\s+|$)~s',
                            $attributes,
                            $attribute,
                            0,
                            $offset,
                        ) !== 1
                    ) {
                        throw new RuntimeException(
                            'Unsupported component attribute syntax; use quoted contract attributes.',
                        );
                    }
                    $offset += strlen($attribute[0]);
                    $value = $attribute[3] ?? '';
                    if (str_starts_with($attribute[1], ':')) {
                        if ($value === '') {
                            throw new RuntimeException('Bound component attributes require a quoted expression.');
                        }
                        $this->parse('<?php '.$value.';', $slug);
                    } else {
                        $this->parse(Blade::compileString($value), $slug);
                    }
                }

                return '';
            },
            $source,
        );
        $this->parse(Blade::compileString($source), $slug);
    }

    private function parse(string $php, string $slug): void
    {
        try {
            $nodes = new ParserFactory()
                ->createForNewestSupportedVersion()
                ->parse($php) ?? [];
            foreach ($nodes as $node) {
                $this->inspect($node, $slug);
            }
        } catch (\PhpParser\Error $exception) {
            throw new RuntimeException('Invalid theme PHP/Blade: '.$exception->getMessage());
        }
    }

    private function inspect(Node $node, string $slug): void
    {
        $type = $node->getType();
        $allowed = [
            'Stmt_InlineHTML',
            'Stmt_Expression',
            'Stmt_Echo',
            'Stmt_If',
            'Stmt_ElseIf',
            'Stmt_Else',
            'Stmt_Foreach',
            'Stmt_Return',
            'Stmt_Nop',
            'Stmt_Break',
            'Stmt_Continue',
            'Expr_Variable',
            'Expr_Assign',
            'Expr_ArrayDimFetch',
            'Expr_Array',
            'ArrayItem',
            'Expr_ArrayItem',
            'Expr_Ternary',
            'Expr_BooleanNot',
            'Expr_UnaryMinus',
            'Expr_UnaryPlus',
            'Expr_ConstFetch',
            'Expr_Isset',
            'Expr_Empty',
            'Expr_FuncCall',
            'Expr_MethodCall',
            'Expr_NullsafeMethodCall',
            'Expr_PropertyFetch',
            'Expr_NullsafePropertyFetch',
            'Expr_Closure',
            'Expr_ArrowFunction',
            'Param',
            'Arg',
            'Identifier',
            'Name',
            'Scalar_String',
            'Scalar_Int',
            'Scalar_Float',
        ];
        if (
            ! in_array($type, $allowed, true)
            && ! str_starts_with($type, 'Expr_BinaryOp_')
            && ! in_array($type, ['Expr_Cast_Int', 'Expr_Cast_Double', 'Expr_Cast_String', 'Expr_Cast_Bool'], true)
        ) {
            throw new RuntimeException('PHP syntax is outside the presentation allowlist: '.$type);
        }
        if ($node instanceof Node\Stmt\Echo_) {
            foreach ($node->exprs as $expression) {
                $escaped =
                    $expression instanceof Node\Expr\FuncCall
                    && $expression->name instanceof Node\Name
                    && $expression->name->toString() === 'e';
                $lines =
                    $expression instanceof Node\Expr\FuncCall
                    && $expression->name instanceof Node\Name
                    && $expression->name->toString() === 'nl2br'
                    && ($expression->args[0]->value ?? null) instanceof Node\Expr\FuncCall
                    && $expression->args[0]->value->name instanceof Node\Name
                    && $expression->args[0]->value->name->toString() === 'e';
                $include =
                    $expression instanceof Node\Expr\MethodCall
                    && $expression->name instanceof Node\Identifier
                    && $expression->name->name === 'render';
                if (! $escaped && ! $lines && ! $include) {
                    throw new RuntimeException(
                        'Theme output must be escaped, escaped line breaks, or a checked include.',
                    );
                }
            }
        }
        if (
            $node instanceof Node\Expr\Variable
            && (
                ! is_string($node->name)
                || in_array($node->name, ['GLOBALS', 'this', '_SERVER', '_ENV', '_GET', '_POST', '_COOKIE', '_SESSION', '_FILES', '_REQUEST'], true)
            )
        ) {
            throw new RuntimeException('Dynamic variables and application globals are forbidden.');
        }
        if ($node instanceof Node\Expr\Assign && ! $node->var instanceof Node\Expr\Variable) {
            throw new RuntimeException('Only local scalar/array assignment is permitted.');
        }
        if ($node instanceof Node\Expr\FuncCall) {
            if (! $node->name instanceof Node\Name || ! in_array($node->name->toString(), self::FUNCTIONS, true)) {
                throw new RuntimeException(
                    'Function is outside the pure presentation allowlist: '
                    .($node->name instanceof Node\Name ? $node->name->toString() : 'dynamic'),
                );
            }
            if (
                $node->name->toString() === 'preg_replace_callback'
                && ! ($node->args[1]->value ?? null) instanceof Node\Expr\Closure
            ) {
                throw new RuntimeException('Callback must be an inline checked closure.');
            }
        }
        if ($node instanceof Node\Expr\PropertyFetch || $node instanceof Node\Expr\NullsafePropertyFetch) {
            if (! $node->name instanceof Node\Identifier || str_starts_with($node->name->name, '__')) {
                throw new RuntimeException('Dynamic or magic properties are forbidden.');
            }
        }
        if ($node instanceof Node\Expr\MethodCall || $node instanceof Node\Expr\NullsafeMethodCall) {
            $method = $node->name instanceof Node\Identifier ? $node->name->name : '';
            $receiver = $node->var instanceof Node\Expr\Variable ? $node->var->name : null;
            $allowed =
                $receiver === 'gradient' && $method === 'css'
                || $receiver === '__env'
                && in_array($method, ['addLoop', 'incrementLoopIndices', 'getLastLoop', 'popLoop', 'make'], true)
                || $method === 'render'
                && $node->var instanceof Node\Expr\MethodCall
                && $node->var->name instanceof Node\Identifier
                && $node->var->name->name === 'make';
            if (! $allowed) {
                throw new RuntimeException('Method call is outside the presentation allowlist: '.$method);
            }
            if ($method === 'make') {
                $view = $node->args[0]->value ?? null;
                $name = $view instanceof Node\Scalar\String_ ? $view->value : '';
                if (
                    ! in_array(
                        $name,
                        array_map(fn (string $part): string => 'pages.components.'.$part, self::COMPONENTS),
                        true,
                    )
                    && preg_match('/\Athemes::'.preg_quote($slug, '/').'\.partials\.[a-zA-Z0-9_.-]+\z/', $name) !== 1
                ) {
                    throw new RuntimeException('Includes must name a contract component or an own package partial.');
                }
            }
        }
        foreach ($node->getSubNodeNames() as $name) {
            $child = $node->$name;
            foreach (is_array($child) ? $child : [$child] as $item) {
                if (! $item instanceof Node) {
                    continue;
                }

                $this->inspect($item, $slug);
            }
        }
    }
}
