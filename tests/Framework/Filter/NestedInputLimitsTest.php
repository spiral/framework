<?php

declare(strict_types=1);

namespace Spiral\Tests\Framework\Filter;

use Spiral\Filters\Exception\NestedInputLimitException;
use Spiral\Filters\Exception\ValidationException;
use Spiral\Tests\Filters\Fixtures\TreeFilter;

final class NestedInputLimitsTest extends FilterTestCase
{
    public function testAppliesDefaultLimits(): void
    {
        try {
            // 1 + 1000 filters for the first branch leave 998 for the 1000 leaves of the second one.
            $this->getFilter(TreeFilter::class, [
                'branches' => [
                    ['leaves' => \array_fill(0, 1000, ['name' => 'x'])],
                    ['leaves' => \array_fill(0, 1000, ['name' => 'x'])],
                ],
            ]);
            self::fail('The limit is not applied.');
        } catch (NestedInputLimitException $e) {
            self::assertInstanceOf(ValidationException::class, $e);
            self::assertSame(422, $e->getCode());
            self::assertSame('The number of nested filters exceeds the limit of 2000.', $e->getMessage());
            // Rejected as a whole array: the mappers count with the instance the provider fills.
            self::assertSame(['branches' => [1 => ['leaves' => [$e->reason]]]], $e->errors);
        }
    }

    public function testRejectsLongKeyByDefault(): void
    {
        $this->expectException(NestedInputLimitException::class);

        $this->getFilter(TreeFilter::class, [
            'branches' => [\str_repeat('k', 1025) => ['leaves' => []]],
        ]);
    }
}
