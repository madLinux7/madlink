<?php

declare(strict_types=1);

namespace App\Theming\Review;

use Closure;
use Illuminate\View\Compilers\BladeCompiler;
use Illuminate\View\Compilers\ComponentTagCompiler;
use Override;
use PhpParser\Error;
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
        if (preg_match('/\$__|get_defined_vars|\$GLOBALS|\$_[A-Z]|@__raw_block_|-COMPONENT-CLASS##|\x00/', $source)) {
            throw new RuntimeException('Theme cannot access compiler state or globals.');
        }
        // A copy of the real compiler: it sets raw blocks and comments aside before component tags are read, as at runtime.
        $blade = clone app(BladeCompiler::class);
        $blade->withoutComponentTags();
        $blade->precompiler(fn (string $template): string => $this->withoutComponentTags($template, $blade, $slug));
        $this->parse($blade->compileString($source), $slug);
    }

    /** Checks every tag Blade's own grammar reads as a component and blanks it; rejects tag-like text Blade would not read as one. */
    private function withoutComponentTags(string $template, BladeCompiler $blade, string $slug): string
    {
        $tags = new class([], [], $blade) extends ComponentTagCompiler
        {
            public Closure $review;

            /** Left alone so a slot tag reaches the component check and fails it. */
            #[Override]
            public function compileSlots(string $value)
            {
                return $value;
            }

            #[Override]
            protected function componentString(string $component, array $attributes)
            {
                ($this->review)($component, $attributes);

                // `<` cannot continue a tag outside a quoted value, so a later pass cannot read text across a checked tag.
                return "<\0>";
            }
        };
        $tags->review = function (string $component, array $attributes) use ($slug): void {
            if (! \in_array(
                $component,
                ['legal.footer', 'theme.page-background', 'theme.qr-code', 'theme.legal-sheet'],
                true,
            )) {
                throw new RuntimeException('Unsupported Blade component: '.$component);
            }
            foreach ($attributes as $value) {
                // `<` is a tag inside a tag; a raw-block placeholder is pasted unescaped into the compiled string.
                if (preg_match('/<|@__raw_block_/', $value)) {
                    throw new RuntimeException('Unsupported component attribute syntax; use quoted contract attributes.');
                }
                $this->parse('<?php '.$value.';', $slug);
            }
        };
        // A space, not nothing: joined text would let `@<x-… />{{ … }}` be checked as the escaped `@{{ … }}`.
        $template = str_replace(
            ["<\0>", "\n@endComponentClass##END-COMPONENT-CLASS##", ' @endComponentClass##END-COMPONENT-CLASS##'],
            ' ',
            $tags->compile($template),
        );
        if (preg_match('/<\s*\/?\s*x[-:]/', $template)) {
            throw new RuntimeException('Unsupported component tag syntax.');
        }

        return $template;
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
        } catch (Error $exception) {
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
            ! \in_array($type, $allowed, true)
            // `|>` calls any callable value, including the string 'system' and [Class, 'method'].
            && ! (str_starts_with($type, 'Expr_BinaryOp_') && $type !== 'Expr_BinaryOp_Pipe')
            && ! \in_array($type, ['Expr_Cast_Int', 'Expr_Cast_Double', 'Expr_Cast_String', 'Expr_Cast_Bool'], true)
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
                ! \is_string($node->name)
                || \in_array($node->name, ['GLOBALS', 'this', '_SERVER', '_ENV', '_GET', '_POST', '_COOKIE', '_SESSION', '_FILES', '_REQUEST'], true)
            )
        ) {
            throw new RuntimeException('Dynamic variables and application globals are forbidden.');
        }
        // A foreach target is an assignment too; PHP 8.6 also accepts a constant-held object there.
        // By reference it writes into the iterated value, which may be application state.
        if (
            $node instanceof Node\Stmt\Foreach_
            && (
                $node->byRef
                || ! $node->valueVar instanceof Node\Expr\Variable
                || $node->keyVar !== null && ! $node->keyVar instanceof Node\Expr\Variable
            )
        ) {
            throw new RuntimeException('Only local scalar/array assignment is permitted.');
        }
        if ($node instanceof Node\Expr\Assign && ! $node->var instanceof Node\Expr\Variable) {
            throw new RuntimeException('Only local scalar/array assignment is permitted.');
        }
        // The checks below read arguments by position.
        if ($node instanceof Node\Arg && ($node->name !== null || $node->unpack)) {
            throw new RuntimeException('Named and unpacked arguments are forbidden.');
        }
        if ($node instanceof Node\Expr\FuncCall) {
            if (! $node->name instanceof Node\Name || ! \in_array($node->name->toString(), self::FUNCTIONS, true)) {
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
                && \in_array($method, ['addLoop', 'incrementLoopIndices', 'getLastLoop', 'popLoop', 'make'], true)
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
                    ! \in_array(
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
            foreach (\is_array($child) ? $child : [$child] as $item) {
                if (! $item instanceof Node) {
                    continue;
                }

                $this->inspect($item, $slug);
            }
        }
    }
}
