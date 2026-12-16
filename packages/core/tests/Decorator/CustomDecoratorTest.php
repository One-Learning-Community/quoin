<?php

declare(strict_types=1);

namespace Quoin\Tests\Decorator;

use PHPUnit\Framework\TestCase;
use Quoin\{Node, Text, View};
use Quoin\Concerns\{HasStyle, HasVariants};
use Quoin\Decorator\Decorator;
use Quoin\Style\{Style, Theme};
use Quoin\Tests\Support\LayoutHarness;

use function Quoin\pt;

final class CustomDecoratorTest extends TestCase
{
    public function test_decorator_may_declare_style_and_variants_properties(): void
    {
        $fancy = Fancy::make('hi')->variant('big');
        self::assertSame('mine', $fancy->mine());
        self::assertSame(['x'], $fancy->extra());
        self::assertSame(['big'], $fancy->variants());

        $theme = Theme::default()->withStyle('fancy', Style::make(padding: \Quoin\Value\Edges::all(pt(4))));
        $result = (new LayoutHarness($theme))->layout($fancy, 200);
        self::assertSame(\Quoin\Layout\Status::Complete, $result->status);
    }

    public function test_decorator_may_declare_methods_named_like_the_trait_helpers(): void
    {
        $node = Helper::make('hi')->background('slate-50')->padding(pt(2), pt(4))->borderColor('red-500');
        self::assertSame('abmine', $node->own());
        self::assertNotNull($node->style()->background);
        self::assertNotNull($node->style()->padding);
        self::assertNotNull($node->style()->borderColor);
    }

    public function test_own_tone_names_are_refused_as_variant_words(): void
    {
        $this->expectException(\Quoin\Exception\InvalidVariant::class);
        Fancy::make('hi')->variant('loud');
    }
}

final class Fancy implements Decorator
{
    use HasStyle;
    use HasVariants;

    private string $style = 'mine';
    /** @var list<string> */
    private array $variants = ['x'];

    private function __construct(private string $label)
    {
    }

    public static function make(string $label): self
    {
        return new self($label);
    }

    public function mine(): string
    {
        return $this->style;
    }

    /** @return list<string> */
    public function extra(): array
    {
        return $this->variants;
    }

    public function partNames(): array
    {
        return ['fancy'];
    }

    /** @return list<string> */
    protected function toneNames(): array
    {
        return ['loud'];
    }

    public function render(): Node
    {
        return View::make(Text::make($this->label))
            ->apply(trim($this->part('fancy') . ' ' . ($this->styleName() ?? '')))
            ->apply($this->style());
    }
}

final class Helper implements Decorator
{
    use HasStyle;
    use HasVariants;

    private function __construct(private string $label)
    {
    }

    public static function make(string $label): self
    {
        return new self($label);
    }

    private static function toColor(string $c): string
    {
        return $c;
    }

    private static function edgesFrom(string $v): string
    {
        return $v;
    }

    private static function setterName(): string
    {
        return 'mine';
    }

    public function own(): string
    {
        return self::toColor('a') . self::edgesFrom('b') . self::setterName();
    }

    public function partNames(): array
    {
        return ['helper'];
    }

    public function render(): Node
    {
        return View::make(Text::make($this->label))->apply($this->style());
    }
}
