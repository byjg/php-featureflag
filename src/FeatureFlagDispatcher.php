<?php

namespace ByJG\FeatureFlag;

use ByJG\FeatureFlag\Attributes\FeatureFlagAttribute;
use ReflectionAttribute;
use ReflectionClass;
use ReflectionException;
use ReflectionMethod;

class FeatureFlagDispatcher
{
    /** @var list<FeatureFlagSelector|FeatureFlagSelectorSet> Selectors in the order they were added */
    protected array $selectors = [];

    protected SearchOrder $searchOrder = SearchOrder::Selector;
    protected array $limitFlags = [];

    public function add(FeatureFlagSelector|FeatureFlagSelectorSet $selector): static
    {
        $this->selectors[] = $selector;

        return $this;
    }

    /**
     * @param class-string $className
     * @throws ReflectionException
     */
    public function addClass(string $className): void
    {
        $reflection = new ReflectionClass($className);
        foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $property) {
            $attributes = $property->getAttributes(FeatureFlagAttribute::class, ReflectionAttribute::IS_INSTANCEOF);
            if (count($attributes) == 0) {
                continue;
            }

            /** @var FeatureFlagAttribute $fieldAttribute */
            $fieldAttribute = $attributes[0]->newInstance();
            $featureFlag = $fieldAttribute->getFeatureFlag();
            $featureValue = $fieldAttribute->getFeatureValue();

            $handler = new StaticMethodHandler($className, $property->getName());

            if ($featureValue === null) {
                $selector = FeatureFlagSelector::whenFlagIsSet($featureFlag, $handler);
            } else {
                $selector = FeatureFlagSelector::whenFlagIs($featureFlag, $featureValue, $handler);
            }

            $this->add($selector);
        }
    }

    public function withSearchOrder(SearchOrder $searchOrder, array $flags = []): static
    {
        if ($searchOrder == SearchOrder::Custom && empty($flags)) {
            throw new \InvalidArgumentException("You must provide the flags when using Custom search order");
        }
        if ($searchOrder != SearchOrder::Custom && !empty($flags)) {
            throw new \InvalidArgumentException("You must not provide the flags when not using Custom search order");
        }

        $this->searchOrder = $searchOrder;
        $this->limitFlags = array_values(array_unique($flags));

        return $this;
    }

    public function dispatch(...$args): int
    {
        $selectors = match ($this->searchOrder) {
            SearchOrder::Selector => $this->selectors,
            SearchOrder::FeatureFlags => $this->selectorsByFlag(array_keys(FeatureFlags::getFlags())),
            SearchOrder::Custom => $this->selectorsByFlag($this->limitFlags),
        };

        $count = 0;
        foreach ($selectors as $selector) {
            $first = $this->firstSelector($selector);
            if ($first === null || !$this->isMatch($selector)) {
                continue;
            }

            $first->invoke(...$args);
            $count++;
            if (!$first->isContinueProcessing()) {
                break;
            }
        }

        return $count;
    }

    /**
     * The selectors grouped by flag name, following the order of $flagNames. Inside a flag they keep the order
     * they were added. A selector set belongs to the first flag it checks.
     */
    protected function selectorsByFlag(array $flagNames): array
    {
        $result = [];
        foreach ($flagNames as $flagName) {
            foreach ($this->selectors as $selector) {
                if ($this->firstSelector($selector)?->getFlagName() === $flagName) {
                    $result[] = $selector;
                }
            }
        }

        return $result;
    }

    protected function firstSelector(FeatureFlagSelector|FeatureFlagSelectorSet $selector): ?FeatureFlagSelector
    {
        if ($selector instanceof FeatureFlagSelector) {
            return $selector;
        }

        $list = $selector->get();
        return empty($list) ? null : reset($list)[0];
    }

    /**
     * A selector matches when its flag is set with a matching value. A selector set matches when all of its
     * conditions match.
     */
    protected function isMatch(FeatureFlagSelector|FeatureFlagSelectorSet $selector): bool
    {
        $conditions = $selector instanceof FeatureFlagSelector ? [$selector] : array_merge(...array_values($selector->get()));

        foreach ($conditions as $condition) {
            $flagName = $condition->getFlagName();
            if (!FeatureFlags::hasFlag($flagName) || !$condition->isMatch($flagName, FeatureFlags::getFlag($flagName))) {
                return false;
            }
        }

        return true;
    }
}
