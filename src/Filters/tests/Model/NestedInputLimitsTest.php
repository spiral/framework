<?php

declare(strict_types=1);

namespace Spiral\Tests\Filters\Model;

use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Http\Message\ServerRequestInterface;
use Spiral\Attributes\Factory;
use Spiral\Attributes\ReaderInterface;
use Spiral\Filter\InputScope;
use Spiral\Filters\Config\FiltersConfig;
use Spiral\Filters\Exception\NestedInputLimitException;
use Spiral\Filters\Exception\ValidationException;
use Spiral\Filters\Model\FilterBag;
use Spiral\Filters\Model\FilterProvider;
use Spiral\Filters\Model\FilterProviderInterface;
use Spiral\Filters\Model\Interceptor\Core;
use Spiral\Filters\Model\Mapper\CasterRegistry;
use Spiral\Filters\Model\Mapper\CasterRegistryInterface;
use Spiral\Filters\Model\NestedInputLimits;
use Spiral\Http\Request\InputManager;
use Spiral\Interceptors\Context\CallContextInterface;
use Spiral\Interceptors\HandlerInterface;
use Spiral\Tests\Filters\BaseTestCase;
use Spiral\Tests\Filters\Fixtures\BranchesDefinitionFilter;
use Spiral\Tests\Filters\Fixtures\ItemsDefinitionFilter;
use Spiral\Tests\Filters\Fixtures\QueryListFilter;
use Spiral\Tests\Filters\Fixtures\RejectingListFilter;
use Spiral\Tests\Filters\Fixtures\RejectingWrapperFilter;
use Spiral\Tests\Filters\Fixtures\TreeFilter;
use Spiral\Tests\Filters\Fixtures\TwoBranchesFilter;
use Spiral\Tests\Filters\Fixtures\WrappedBranchFilter;
use Spiral\Tests\Filters\Fixtures\WrappedBranchListFilter;

final class NestedInputLimitsTest extends BaseTestCase
{
    /** How many filters the provider has finished building, the root one included. */
    private int $builds = 0;

    public function testBuildsFilterWithinLimits(): void
    {
        $provider = $this->makeProvider(maxNestedFilters: 100, maxNestedKeyLength: 8);

        $filter = $provider->createFilter(TreeFilter::class, $this->input([
            'branches' => [
                'a' => ['leaves' => [['name' => 'x'], ['name' => 'y']]],
                'b' => ['leaves' => [['name' => 'z']]],
            ],
        ]));

        self::assertInstanceOf(TreeFilter::class, $filter);
        self::assertSame('y', $filter->branches['a']->leaves[1]->name);
        self::assertSame('z', $filter->branches['b']->leaves[0]->name);
    }

    public function testRejectsTooManyNestedFilters(): void
    {
        $provider = $this->makeProvider(maxNestedFilters: 10, maxNestedKeyLength: false);

        try {
            $provider->createFilter(TreeFilter::class, $this->input([
                'branches' => [['leaves' => \array_fill(0, 100, ['name' => 'x'])]],
            ]));
            self::fail('The limit is not applied.');
        } catch (NestedInputLimitException $e) {
            self::assertInstanceOf(ValidationException::class, $e);
            self::assertSame('The number of nested filters exceeds the limit of 10.', $e->getMessage());
            self::assertArrayHasKey(0, $e->errors['branches']);
            self::assertArrayHasKey('leaves', $e->errors['branches'][0]);
        }
    }

    public function testCountsNestedFiltersPerRootFilter(): void
    {
        $provider = $this->makeProvider(maxNestedFilters: 10, maxNestedKeyLength: false);
        $data = ['branches' => [['leaves' => [['name' => 'x']]]]];

        // 2 nested filters per root: 6 roots exceed the limit unless the count restarts with each.
        for ($i = 0; $i < 6; ++$i) {
            self::assertInstanceOf(TreeFilter::class, $provider->createFilter(TreeFilter::class, $this->input($data)));
        }
    }

    public function testRejectsTooLongNestedArrayKey(): void
    {
        $provider = $this->makeProvider(maxNestedFilters: false, maxNestedKeyLength: 8);

        try {
            $provider->createFilter(TreeFilter::class, $this->input([
                'branches' => ['short' => ['leaves' => [\str_repeat('k', 9) => ['name' => 'x']]]],
            ]));
            self::fail('The limit is not applied.');
        } catch (NestedInputLimitException $e) {
            self::assertSame('The key of a nested filter exceeds the limit of 8 bytes.', $e->getMessage());
            self::assertSame(
                ['branches' => ['short' => ['leaves' => ['The key of a nested filter exceeds the limit of 8 bytes.']]]],
                $e->errors,
            );
        }
    }

    public function testStopsOnLongKeyBeforeBuildingItsChildren(): void
    {
        $provider = $this->makeProvider(maxNestedFilters: false, maxNestedKeyLength: 1024);

        try {
            // A long key above many elements: each element would carry the key in its input prefix.
            $provider->createFilter(TreeFilter::class, $this->input([
                'branches' => [\str_repeat('è', 1000) => ['leaves' => \array_fill(0, 100, 0)]],
            ]));
            self::fail('The limit is not applied.');
        } catch (NestedInputLimitException) {
        }

        self::assertSame(0, $this->builds);
    }

    public function testFalseDisablesLimits(): void
    {
        $provider = $this->makeProvider(maxNestedFilters: false, maxNestedKeyLength: false);

        $filter = $provider->createFilter(TreeFilter::class, $this->input([
            'branches' => [\str_repeat('k', 2000) => ['leaves' => \array_fill(0, 50, ['name' => 'x'])]],
        ]));

        self::assertCount(50, $filter->branches[\str_repeat('k', 2000)]->leaves);
    }

    public function testNullKeepsDefaultLimits(): void
    {
        $config = new FiltersConfig(['maxNestedFilters' => null, 'maxNestedKeyLength' => null]);

        self::assertSame((new FiltersConfig())->getMaxNestedFilters(), $config->getMaxNestedFilters());
        self::assertSame((new FiltersConfig())->getMaxNestedKeyLength(), $config->getMaxNestedKeyLength());
    }

    public function testDefaultNestedFiltersLimitWithoutConfig(): void
    {
        $limits = new NestedInputLimits();
        $limits->enterFilter();

        for ($i = 0; $i < FiltersConfig::DEFAULT_MAX_NESTED_FILTERS; ++$i) {
            $limits->enterFilter();
            $limits->leaveFilter();
        }

        $this->expectException(NestedInputLimitException::class);
        $limits->enterFilter();
    }

    public function testDefaultKeyLengthLimitWithoutConfig(): void
    {
        $limits = new NestedInputLimits();
        $limits->assertKey('items', \str_repeat('k', FiltersConfig::DEFAULT_MAX_NESTED_KEY_LENGTH));

        $this->expectException(NestedInputLimitException::class);
        $limits->assertKey('items', \str_repeat('k', FiltersConfig::DEFAULT_MAX_NESTED_KEY_LENGTH + 1));
    }

    public function testBuildsEachNestedElementOnce(): void
    {
        $provider = $this->makeProvider(maxNestedFilters: false, maxNestedKeyLength: false);

        $provider->createFilter(TreeFilter::class, $this->input([
            'branches' => [
                ['leaves' => [['name' => 'a'], ['name' => 'b'], ['name' => 'c']]],
                ['leaves' => [['name' => 'd'], ['name' => 'e'], ['name' => 'f']]],
            ],
        ]));

        // The root, 2 branches and 6 leaves.
        self::assertSame(9, $this->builds);
    }

    #[TestWith([8, true])]
    #[TestWith([7, false])]
    public function testLimitCountsEveryNestedFilterOnce(int $limit, bool $passes): void
    {
        $provider = $this->makeProvider(maxNestedFilters: $limit, maxNestedKeyLength: false);

        if (!$passes) {
            $this->expectException(NestedInputLimitException::class);
        }

        // 2 branches and 6 leaves below the root.
        $filter = $provider->createFilter(TreeFilter::class, $this->input([
            'branches' => \array_fill(0, 2, ['leaves' => \array_fill(0, 3, ['name' => 'x'])]),
        ]));

        self::assertInstanceOf(TreeFilter::class, $filter);
    }

    public function testRejectsOversizedArrayBeforeBuildingItsElements(): void
    {
        $provider = $this->makeProvider(maxNestedFilters: 10, maxNestedKeyLength: false);

        try {
            $provider->createFilter(TreeFilter::class, $this->input([
                'branches' => \array_fill(0, 1000, ['leaves' => []]),
            ]));
            self::fail('The limit is not applied.');
        } catch (NestedInputLimitException $e) {
            self::assertSame(['branches' => ['The number of nested filters exceeds the limit of 10.']], $e->errors);
        }

        // Building element by element would have completed 10 branches before the limit stopped it.
        self::assertSame(0, $this->builds);
    }

    public function testKeepsTheViolationAsPrevious(): void
    {
        $provider = $this->makeProvider(maxNestedFilters: false, maxNestedKeyLength: 8);

        try {
            $provider->createFilter(TreeFilter::class, $this->input([
                'branches' => ['short' => ['leaves' => [\str_repeat('k', 9) => ['name' => 'x']]]],
            ]));
            self::fail('The limit is not applied.');
        } catch (NestedInputLimitException $e) {
            self::assertSame(422, $e->getCode());

            $innermost = $e;
            while ($innermost->getPrevious() instanceof NestedInputLimitException) {
                $innermost = $innermost->getPrevious();
            }

            self::assertNotSame($e, $innermost);
            self::assertSame($e->getMessage(), $innermost->getMessage());
            self::assertSame([$innermost->reason], $innermost->errors);
            self::assertSame(['branches' => ['short' => ['leaves' => [$e->reason]]]], $e->errors);
        }
    }

    public function testRejectsOversizedArrayOfFilterDefinition(): void
    {
        $provider = $this->makeProvider(maxNestedFilters: 10, maxNestedKeyLength: false);

        try {
            $provider->createFilter(ItemsDefinitionFilter::class, $this->input([
                'items' => \array_fill(0, 100, ['name' => 'x']),
            ]));
            self::fail('The limit is not applied.');
        } catch (NestedInputLimitException $e) {
            self::assertSame(['items' => [$e->reason]], $e->errors);
        }

        self::assertSame(0, $this->builds);
    }

    public function testRejectsLongKeyInArrayOfFilterDefinition(): void
    {
        $provider = $this->makeProvider(maxNestedFilters: false, maxNestedKeyLength: 8);

        try {
            $provider->createFilter(ItemsDefinitionFilter::class, $this->input([
                'items' => [\str_repeat('k', 9) => ['name' => 'x']],
            ]));
            self::fail('The limit is not applied.');
        } catch (NestedInputLimitException $e) {
            self::assertSame(['items' => [$e->reason]], $e->errors);
        }
    }

    public function testRethrowsViolationFromElementOfFilterDefinitionWithItsPath(): void
    {
        $provider = $this->makeProvider(maxNestedFilters: 10, maxNestedKeyLength: false);

        try {
            $provider->createFilter(BranchesDefinitionFilter::class, $this->input([
                'branch' => ['leaves' => []],
                'branches' => [['leaves' => \array_fill(0, 20, ['name' => 'x'])]],
            ]));
            self::fail('The limit is not applied.');
        } catch (NestedInputLimitException $e) {
            self::assertSame(['branches' => [0 => ['leaves' => [$e->reason]]]], $e->errors);
        }
    }

    public function testRethrowsViolationFromNestedFilterOfFilterDefinitionWithItsPath(): void
    {
        $provider = $this->makeProvider(maxNestedFilters: 10, maxNestedKeyLength: false);

        try {
            $provider->createFilter(BranchesDefinitionFilter::class, $this->input([
                'branch' => ['leaves' => \array_fill(0, 20, ['name' => 'x'])],
            ]));
            self::fail('The limit is not applied.');
        } catch (NestedInputLimitException $e) {
            self::assertSame(['branch' => ['leaves' => [$e->reason]]], $e->errors);
        }
    }

    public function testLimitsElementsThatOnlyTheIteratedSourceHas(): void
    {
        $provider = $this->makeProvider(maxNestedFilters: 10, maxNestedKeyLength: false);

        // The attribute reads the query, the mapping schema iterates the body.
        try {
            $provider->createFilter(QueryListFilter::class, $this->input(
                ['items' => \array_fill(0, 100, ['name' => 'x'])],
                query: ['items' => [['name' => 'x']]],
            ));
            self::fail('The limit is not applied.');
        } catch (NestedInputLimitException $e) {
            self::assertSame(['items' => [$e->reason]], $e->errors);
        }

        // Only the element from the query is built before the rest is rejected.
        self::assertSame(1, $this->builds);
    }

    public function testRejectsLongKeyThatOnlyTheIteratedSourceHas(): void
    {
        $provider = $this->makeProvider(maxNestedFilters: false, maxNestedKeyLength: 8);

        $this->expectException(NestedInputLimitException::class);

        $provider->createFilter(QueryListFilter::class, $this->input(
            ['items' => [\str_repeat('k', 9) => ['name' => 'x']]],
            query: ['items' => [['name' => 'x']]],
        ));
    }

    public function testBuildsFailedElementOnce(): void
    {
        // Each failed element counts once: a second build of the three would exceed the limit.
        $provider = $this->makeProvider(maxNestedFilters: 3, maxNestedKeyLength: false, validate: true);

        try {
            $provider->createFilter(RejectingListFilter::class, $this->input([
                'items' => \array_fill(0, 3, ['name' => 'x']),
            ]));
            self::fail('The elements are not rejected.');
        } catch (NestedInputLimitException $e) {
            self::fail('A failed element is built again: ' . $e->getMessage());
        } catch (ValidationException $e) {
            self::assertSame([0, 1, 2], \array_keys($e->errors['items']));
        }

        // The three elements and the root.
        self::assertSame(4, $this->builds);
    }

    public function testRethrowsViolationFromNestedFilterWithItsPath(): void
    {
        $provider = $this->makeProvider(maxNestedFilters: 10, maxNestedKeyLength: false);

        try {
            $provider->createFilter(WrappedBranchListFilter::class, $this->input([
                'items' => [['branch' => ['leaves' => \array_fill(0, 20, ['name' => 'x'])]]],
            ]));
            self::fail('The limit is not applied.');
        } catch (NestedInputLimitException $e) {
            self::assertSame(['items' => [0 => ['branch' => ['leaves' => [$e->reason]]]]], $e->errors);
        }

        self::assertSame(0, $this->builds);
    }

    public function testNextRootFilterPassesAfterFailedNestedFilter(): void
    {
        $provider = $this->makeProvider(maxNestedFilters: 3, maxNestedKeyLength: false, validate: true);

        try {
            $provider->createFilter(RejectingListFilter::class, $this->input([
                'items' => \array_fill(0, 3, ['name' => 'x']),
            ]));
            self::fail('The elements are not rejected.');
        } catch (ValidationException) {
        }

        // Within the limit only if the failed builds above have been left: the count restarts at the root.
        $filter = $provider->createFilter(TreeFilter::class, $this->input([
            'branches' => [['leaves' => [['name' => 'x'], ['name' => 'y']]]],
        ]));

        self::assertSame('y', $filter->branches[0]->leaves[1]->name);
    }

    public function testNextRootFilterPassesAfterViolation(): void
    {
        $provider = $this->makeProvider(maxNestedFilters: 3, maxNestedKeyLength: false);

        try {
            $provider->createFilter(TreeFilter::class, $this->input([
                'branches' => [['leaves' => [['name' => 'x']]], ['leaves' => [['name' => 'x']]]],
            ]));
            self::fail('The limit is not applied.');
        } catch (NestedInputLimitException) {
        }

        $filter = $provider->createFilter(TreeFilter::class, $this->input([
            'branches' => [['leaves' => [['name' => 'x'], ['name' => 'y']]]],
        ]));

        self::assertSame('y', $filter->branches[0]->leaves[1]->name);
    }

    public function testBuildsNestedFilterOnce(): void
    {
        $provider = $this->makeProvider(maxNestedFilters: false, maxNestedKeyLength: false);

        $provider->createFilter(WrappedBranchFilter::class, $this->input([
            'branch' => ['leaves' => [['name' => 'a'], ['name' => 'b']]],
        ]));

        // The root, the branch and 2 leaves.
        self::assertSame(4, $this->builds);
    }

    public function testBuildsFailedNestedFilterOnce(): void
    {
        $provider = $this->makeProvider(maxNestedFilters: false, maxNestedKeyLength: false, validate: true);

        try {
            $provider->createFilter(RejectingWrapperFilter::class, $this->input(['leaf' => ['name' => 'x']]));
            self::fail('The nested filter is not rejected.');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('leaf', $e->errors);
        }

        // The nested filter and the root.
        self::assertSame(2, $this->builds);
    }

    public function testRejectsArrayThatExceedsWhatIsLeftOfTheLimit(): void
    {
        $provider = $this->makeProvider(maxNestedFilters: 10, maxNestedKeyLength: false);

        try {
            // 1 + 5 filters for the first branch leave 3 for the 9 leaves of the second one.
            $provider->createFilter(TreeFilter::class, $this->input([
                'branches' => [
                    ['leaves' => \array_fill(0, 5, ['name' => 'x'])],
                    ['leaves' => \array_fill(0, 9, ['name' => 'x'])],
                ],
            ]));
            self::fail('The limit is not applied.');
        } catch (NestedInputLimitException $e) {
            self::assertSame(['branches' => [1 => ['leaves' => [$e->reason]]]], $e->errors);
        }

        // The first branch and its leaves; none of the leaves of the second one.
        self::assertSame(6, $this->builds);
    }

    public function testProviderWithoutLimitsSharesThemWithTheMappers(): void
    {
        $this->makeProvider(maxNestedFilters: 10, maxNestedKeyLength: false);
        $provider = new FilterProvider($this->container, $this->container, new Core());
        $this->container->bind(FilterProviderInterface::class, $provider);

        try {
            // The mappers see what is left of the limit only when they count with the provider.
            $provider->createFilter(TreeFilter::class, $this->input([
                'branches' => [
                    ['leaves' => \array_fill(0, 5, ['name' => 'x'])],
                    ['leaves' => \array_fill(0, 9, ['name' => 'x'])],
                ],
            ]));
            self::fail('The limit is not applied.');
        } catch (NestedInputLimitException $e) {
            self::assertSame(['branches' => [1 => ['leaves' => [$e->reason]]]], $e->errors);
        }
    }

    public function testStopsAtViolationInNestedArrayElement(): void
    {
        $provider = $this->makeProvider(maxNestedFilters: false, maxNestedKeyLength: 8);

        try {
            $provider->createFilter(TreeFilter::class, $this->input([
                'branches' => [
                    ['leaves' => [\str_repeat('k', 9) => ['name' => 'x']]],
                    ['leaves' => [['name' => 'x']]],
                ],
            ]));
            self::fail('The limit is not applied.');
        } catch (NestedInputLimitException) {
        }

        // The valid second branch is not built.
        self::assertSame(0, $this->builds);
    }

    public function testStopsAtViolationInNestedFilter(): void
    {
        $provider = $this->makeProvider(maxNestedFilters: false, maxNestedKeyLength: 8);

        try {
            $provider->createFilter(TwoBranchesFilter::class, $this->input([
                'first' => ['leaves' => [\str_repeat('k', 9) => ['name' => 'x']]],
                'second' => ['leaves' => [['name' => 'x']]],
            ]));
            self::fail('The limit is not applied.');
        } catch (NestedInputLimitException $e) {
            self::assertSame(['first' => ['leaves' => [$e->reason]]], $e->errors);
        }

        // The valid second branch is not built.
        self::assertSame(0, $this->builds);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->container->bindSingleton(ReaderInterface::class, (new Factory())->create());
        $this->container->bindSingleton(CasterRegistryInterface::class, new CasterRegistry([]));
    }

    /**
     * @param bool $validate Throw the errors of a filter, as the validation interceptor does, so they
     *        reach the parent filter.
     */
    private function makeProvider(
        int|false $maxNestedFilters,
        int|false $maxNestedKeyLength,
        bool $validate = false,
    ): FilterProvider {
        $this->container->bindSingleton(NestedInputLimits::class, new NestedInputLimits(new FiltersConfig([
            'maxNestedFilters' => $maxNestedFilters,
            'maxNestedKeyLength' => $maxNestedKeyLength,
        ])));

        $core = new class($this->builds, $validate) implements HandlerInterface {
            private readonly Core $core;

            public function __construct(
                private int &$builds,
                private readonly bool $validate,
            ) {
                $this->core = new Core();
            }

            public function handle(CallContextInterface $context): mixed
            {
                ++$this->builds;

                $bag = $context->getArguments()['filterBag'];
                Assert::assertInstanceOf(FilterBag::class, $bag);
                if ($this->validate && $bag->errors !== []) {
                    throw new ValidationException($bag->errors);
                }

                return $this->core->handle($context);
            }
        };

        $provider = $this->container->make(FilterProvider::class, ['core' => $core]);
        $this->container->bind(FilterProviderInterface::class, $provider);

        return $provider;
    }

    private function input(array $body, array $query = []): InputScope
    {
        $this->container->bind(
            ServerRequestInterface::class,
            (new ServerRequest('POST', '/'))->withParsedBody($body)->withQueryParams($query),
        );

        return new InputScope(new InputManager($this->container));
    }
}
