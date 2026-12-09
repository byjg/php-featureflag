<?php

namespace Tests;

use ByJG\FeatureFlag\FeatureFlagDispatcher;
use ByJG\FeatureFlag\FeatureFlagHandlerInterface;
use ByJG\FeatureFlag\FeatureFlags;
use ByJG\FeatureFlag\FeatureFlagSelector;
use ByJG\FeatureFlag\SearchOrder;
use PHPUnit\Framework\TestCase;

class FeatureFlagDispatcherCustomOrderTest extends TestCase
{
    private array $called = [];

    public function setUp(): void
    {
        FeatureFlags::addFlag('flag1', 'value1');
    }

    public function tearDown(): void
    {
        FeatureFlags::clearFlags();
        $this->called = [];
    }

    private function dispatcher(): FeatureFlagDispatcher
    {
        return (new FeatureFlagDispatcher())
            ->add(FeatureFlagSelector::whenFlagIsSet('flag1', $this->recorder('flag1')))
            ->add(FeatureFlagSelector::whenFlagIs('flag2', 'on', $this->recorder('flag2')));
    }

    private function recorder(string $name): FeatureFlagHandlerInterface
    {
        return new class ($this->called, $name) implements FeatureFlagHandlerInterface {
            public function __construct(private array &$called, private string $name)
            {
            }

            public function execute(mixed ...$args): mixed
            {
                $this->called[] = $this->name;
                return null;
            }
        };
    }

    public function testCustomOrderSeesAFlagAddedAfterwards(): void
    {
        $dispatcher = $this->dispatcher()->withSearchOrder(SearchOrder::Custom, ['flag1', 'flag2']);

        FeatureFlags::addFlag('flag2', 'on');

        $this->assertSame(2, $dispatcher->dispatch());
        $this->assertSame(['flag1', 'flag2'], $this->called);
    }

    public function testCustomOrderSeesTheCurrentValueOfAFlag(): void
    {
        FeatureFlags::addFlag('flag2', 'off');
        $dispatcher = $this->dispatcher()->withSearchOrder(SearchOrder::Custom, ['flag2']);

        FeatureFlags::addFlag('flag2', 'on');

        $this->assertSame(1, $dispatcher->dispatch());
        $this->assertSame(['flag2'], $this->called);
    }

    public function testInvalidSearchOrderLeavesTheDispatcherUnchanged(): void
    {
        $dispatcher = $this->dispatcher();

        try {
            $dispatcher->withSearchOrder(SearchOrder::Custom);
            $this->fail('Custom without flags must throw');
        } catch (\InvalidArgumentException) {
        }

        // Still in the default Selector order, so flag1 is dispatched
        $this->assertSame(1, $dispatcher->dispatch());
        $this->assertSame(['flag1'], $this->called);
    }
}
