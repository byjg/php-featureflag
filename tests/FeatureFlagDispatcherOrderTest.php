<?php

namespace Tests;

use ByJG\FeatureFlag\FeatureFlagDispatcher;
use ByJG\FeatureFlag\FeatureFlagHandlerInterface;
use ByJG\FeatureFlag\FeatureFlags;
use ByJG\FeatureFlag\FeatureFlagSelector;
use ByJG\FeatureFlag\FeatureFlagSelectorSet;
use ByJG\FeatureFlag\SearchOrder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class FeatureFlagDispatcherOrderTest extends TestCase
{
    private array $called = [];

    public function tearDown(): void
    {
        FeatureFlags::clearFlags();
        $this->called = [];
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

    public function testSelectorOrderRunsHandlersInInsertionOrder(): void
    {
        FeatureFlags::addFlag('a');
        FeatureFlags::addFlag('b');

        $dispatcher = (new FeatureFlagDispatcher())
            ->add(FeatureFlagSelector::whenFlagIsSet('a', $this->recorder('s1')))
            ->add(FeatureFlagSelector::whenFlagIsSet('b', $this->recorder('s2')))
            ->add(FeatureFlagSelector::whenFlagIsSet('a', $this->recorder('s3')));

        $this->assertSame(3, $dispatcher->dispatch());
        $this->assertSame(['s1', 's2', 's3'], $this->called);
    }

    public function testSelectorOrderKeepsSelectorSetsInInsertionOrder(): void
    {
        FeatureFlags::addFlag('a');
        FeatureFlags::addFlag('b');

        $dispatcher = (new FeatureFlagDispatcher())
            ->add(FeatureFlagSelector::whenFlagIsSet('a', $this->recorder('s1')))
            ->add(FeatureFlagSelector::whenFlagIsSet('b', $this->recorder('s2')))
            ->add(FeatureFlagSelectorSet::instance($this->recorder('set'))->whenFlagIsSet('a')->whenFlagIsSet('b'));

        $this->assertSame(3, $dispatcher->dispatch());
        $this->assertSame(['s1', 's2', 'set'], $this->called);
    }

    public static function stopPropagationProvider(): array
    {
        // Flags are defined as a, then b. Selectors are added as s1(a), s2(b), s3(a).
        return [
            'Selector, stop on s1' => [SearchOrder::Selector, [], 's1', ['s1']],
            'Selector, stop on s2' => [SearchOrder::Selector, [], 's2', ['s1', 's2']],
            'FeatureFlags, stop on s1' => [SearchOrder::FeatureFlags, [], 's1', ['s1']],
            'FeatureFlags, stop on s3' => [SearchOrder::FeatureFlags, [], 's3', ['s1', 's3']],
            'Custom a,b, stop on s1' => [SearchOrder::Custom, ['a', 'b'], 's1', ['s1']],
            'Custom b,a, stop on s2' => [SearchOrder::Custom, ['b', 'a'], 's2', ['s2']],
        ];
    }

    #[DataProvider('stopPropagationProvider')]
    public function testStopPropagationStopsEveryLaterHandler(SearchOrder $searchOrder, array $flags, string $stopOn, array $expected): void
    {
        FeatureFlags::addFlag('a');
        FeatureFlags::addFlag('b');

        $dispatcher = new FeatureFlagDispatcher();
        foreach (['s1' => 'a', 's2' => 'b', 's3' => 'a'] as $name => $flag) {
            $selector = FeatureFlagSelector::whenFlagIsSet($flag, $this->recorder($name));
            $dispatcher->add($name === $stopOn ? $selector->stopPropagation() : $selector);
        }
        $dispatcher->withSearchOrder($searchOrder, $flags);

        $this->assertSame(count($expected), $dispatcher->dispatch());
        $this->assertSame($expected, $this->called);
    }

    public function testMaintenanceModeExampleFromTheDocs(): void
    {
        FeatureFlags::addFlag('feature-a');
        FeatureFlags::addFlag('feature-b');
        FeatureFlags::addFlag('maintenance-mode');

        $dispatcher = new FeatureFlagDispatcher();
        $dispatcher->add(
            FeatureFlagSelector::whenFlagIsSet('maintenance-mode', $this->recorder('maintenance'))
                ->stopPropagation()
        );
        $dispatcher->add(FeatureFlagSelector::whenFlagIsSet('feature-a', $this->recorder('a')));
        $dispatcher->add(FeatureFlagSelector::whenFlagIsSet('feature-b', $this->recorder('b')));

        $this->assertSame(1, $dispatcher->dispatch());
        $this->assertSame(['maintenance'], $this->called);
    }

    public function testCustomOrderFollowsTheGivenList(): void
    {
        foreach (['feature-1', 'feature-2', 'feature-3', 'feature-4'] as $flag) {
            FeatureFlags::addFlag($flag, 'on');
        }

        $dispatcher = (new FeatureFlagDispatcher())
            ->add(FeatureFlagSelector::whenFlagIs('feature-1', 'on', $this->recorder('h1')))
            ->add(FeatureFlagSelector::whenFlagIs('feature-2', 'on', $this->recorder('h2')))
            ->add(FeatureFlagSelector::whenFlagIs('feature-3', 'on', $this->recorder('h3')))
            ->add(FeatureFlagSelector::whenFlagIs('feature-4', 'on', $this->recorder('h4')))
            ->withSearchOrder(SearchOrder::Custom, ['feature-4', 'feature-2']);

        $this->assertSame(2, $dispatcher->dispatch());
        $this->assertSame(['h4', 'h2'], $this->called);
    }

    public function testCustomOrderMatchesASelectorSetWithOnlyItsFirstFlagListed(): void
    {
        FeatureFlags::addFlag('a', 'x');
        FeatureFlags::addFlag('b', 'y');

        $dispatcher = (new FeatureFlagDispatcher())
            ->add(FeatureFlagSelectorSet::instance($this->recorder('set'))->whenFlagIs('a', 'x')->whenFlagIs('b', 'y'))
            ->withSearchOrder(SearchOrder::Custom, ['a']);

        $this->assertSame(1, $dispatcher->dispatch());
        $this->assertSame(['set'], $this->called);
    }

    public function testCustomOrderChecksEveryConditionOfASelectorSet(): void
    {
        FeatureFlags::addFlag('a', 'x');
        FeatureFlags::addFlag('b', 'other');

        $dispatcher = (new FeatureFlagDispatcher())
            ->add(FeatureFlagSelectorSet::instance($this->recorder('set'))->whenFlagIs('a', 'x')->whenFlagIs('b', 'y'))
            ->withSearchOrder(SearchOrder::Custom, ['a']);

        $this->assertSame(0, $dispatcher->dispatch());
        $this->assertSame([], $this->called);
    }

    public function testSelectorSetChecksEveryConditionOfItsFirstFlag(): void
    {
        FeatureFlags::addFlag('a', 'x');

        $dispatcher = (new FeatureFlagDispatcher())
            ->add(FeatureFlagSelectorSet::instance($this->recorder('set'))->whenFlagIsSet('a')->whenFlagIs('a', 'y'));

        $this->assertSame(0, $dispatcher->dispatch());
        $this->assertSame([], $this->called);
    }

    public function testCustomOrderRunsAFlagListedTwiceOnce(): void
    {
        FeatureFlags::addFlag('a');

        $dispatcher = (new FeatureFlagDispatcher())
            ->add(FeatureFlagSelector::whenFlagIsSet('a', $this->recorder('s1')))
            ->withSearchOrder(SearchOrder::Custom, ['a', 'a']);

        $this->assertSame(1, $dispatcher->dispatch());
        $this->assertSame(['s1'], $this->called);
    }
}
