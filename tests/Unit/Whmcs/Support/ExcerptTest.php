<?php

declare(strict_types=1);

namespace SignNet\Tests\Unit\Whmcs\Support;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SignNet\Whmcs\Support\Excerpt;

final class ExcerptTest extends TestCase
{
    #[Test]
    public function itKeepsATextThatFits(): void
    {
        self::assertSame('Zoë & Co', Excerpt::of('Zoë & Co', 8));
    }

    #[Test]
    public function itCutsALongerTextToTheLengthTheEllipsisIncluded(): void
    {
        self::assertSame('Zoë & …', Excerpt::of('Zoë & Co', 7));
    }
}
