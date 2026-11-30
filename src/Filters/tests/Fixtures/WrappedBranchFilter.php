<?php

declare(strict_types=1);

namespace Spiral\Tests\Filters\Fixtures;

use Spiral\Filters\Attribute\NestedFilter;
use Spiral\Filters\Model\Filter;

final class WrappedBranchFilter extends Filter
{
    #[NestedFilter(class: BranchFilter::class)]
    public BranchFilter $branch;
}
