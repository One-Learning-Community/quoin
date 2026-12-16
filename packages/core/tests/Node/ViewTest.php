<?php

declare(strict_types=1);

namespace Quoin\Tests\Node;

use PHPUnit\Framework\TestCase;
use Quoin\Style\{Justify, TextAlign};
use Quoin\View;

final class ViewTest extends TestCase
{
    public function test_justify_text_does_not_collide_with_flex_justify(): void
    {
        self::assertSame(TextAlign::Justify, View::make()->justifyText()->style()->textAlign);
        self::assertNull(View::make()->justifyText()->style()->justify);

        $flex = View::make()->justify('center')->style();
        self::assertSame(Justify::Center, $flex->justify);
        self::assertNull($flex->textAlign);
    }
}
