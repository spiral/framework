<?php

declare(strict_types=1);

namespace Spiral\Tests\Filters\Fixtures;

use Spiral\Filters\Model\Filter;
use Spiral\Filters\Model\FilterDefinitionInterface;
use Spiral\Filters\Model\HasFilterDefinition;

/**
 * Declares a nested filter and a nested array of branches only in the mapping schema, so
 * {@see \Spiral\Filters\Model\Schema\InputMapper} builds them alone.
 */
final class BranchesDefinitionFilter extends Filter implements HasFilterDefinition
{
    public function filterDefinition(): FilterDefinitionInterface
    {
        return new class implements FilterDefinitionInterface {
            public function mappingSchema(): array
            {
                return [
                    'branch' => [BranchFilter::class, 'branch'],
                    'branches' => [BranchFilter::class, 'branches.*'],
                ];
            }
        };
    }
}
