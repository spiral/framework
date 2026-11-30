<?php

declare(strict_types=1);

namespace Spiral\Tests\Framework\Filter;

use Spiral\Filters\Config\FiltersConfig;
use Spiral\Filters\Exception\NestedInputLimitException;
use Spiral\Filters\Exception\ValidationException;
use Spiral\Tests\Filters\Fixtures\TreeFilter;

final class NestedInputLimitsTest extends FilterTestCase
{
    public function testAppliesDefaultLimits(): void
    {
        $half = \intdiv(FiltersConfig::DEFAULT_MAX_NESTED_FILTERS, 2);

        try {
            // The first branch and its leaves leave too few filters for the leaves of the second one.
            $this->getFilter(TreeFilter::class, [
                'branches' => [
                    ['leaves' => \array_fill(0, $half, ['name' => 'x'])],
                    ['leaves' => \array_fill(0, $half, ['name' => 'x'])],
                ],
            ]);
            self::fail('The limit is not applied.');
        } catch (NestedInputLimitException $e) {
            self::assertInstanceOf(ValidationException::class, $e);
            self::assertSame(422, $e->getCode());
            self::assertSame(
                \sprintf('The number of nested filters exceeds the limit of %d.', FiltersConfig::DEFAULT_MAX_NESTED_FILTERS),
                $e->getMessage(),
            );
            // Rejected as a whole array: the mappers count with the instance the provider fills.
            self::assertSame(['branches' => [1 => ['leaves' => [$e->reason]]]], $e->errors);
        }
    }

    public function testRejectsLongKeyByDefault(): void
    {
        $this->expectException(NestedInputLimitException::class);

        $this->getFilter(TreeFilter::class, [
            'branches' => [\str_repeat('k', FiltersConfig::DEFAULT_MAX_NESTED_KEY_LENGTH + 1) => ['leaves' => []]],
        ]);
    }
}
