<?php

namespace App\Services\Licensing;

use App\Support\PlanFeatures;
use LogicException;

final class AlignExEntitlementCatalog
{
    /**
     * @return array<string, mixed>
     */
    public function catalog(): array
    {
        $modules = (array) config('entitlement_framework.modules', []);
        $groups = (array) config('entitlement_framework.module_groups', []);
        $moduleCapabilities = (array) config('entitlement_framework.module_capabilities', []);
        $featureCapabilities = (array) config('entitlement_framework.feature_capabilities', []);
        $limitCapabilities = (array) config('entitlement_framework.limit_capabilities', []);
        $groupedModules = array_merge(...array_values($groups));
        $moduleKeys = array_keys($modules);
        sort($groupedModules);
        sort($moduleKeys);

        $mappedModuleKeys = array_keys($moduleCapabilities);
        sort($mappedModuleKeys);
        if ($groupedModules !== $moduleKeys || $moduleKeys !== $mappedModuleKeys) {
            throw new LogicException('Every AlignEx entitlement module must be grouped exactly once and have a stable module capability.');
        }

        $featureKeys = collect($modules)->flatMap(
            fn (array $module): array => array_keys((array) ($module['features'] ?? [])),
        )->all();
        $expectedFeatureKeys = array_keys(PlanFeatures::labels());
        $mappedFeatureKeys = array_keys($featureCapabilities);
        sort($featureKeys);
        sort($expectedFeatureKeys);
        sort($mappedFeatureKeys);
        if ($featureKeys !== $expectedFeatureKeys || $featureKeys !== $mappedFeatureKeys) {
            throw new LogicException('Every AlignEx plan feature must appear in exactly one entitlement module with a stable capability key.');
        }

        $packages = [];
        $seenCapabilities = [];
        foreach ($groups as $packageKey => $moduleSlugs) {
            $packageModules = [];
            foreach ($moduleSlugs as $moduleSlug) {
                $module = $modules[$moduleSlug] ?? null;
                $moduleGrant = $moduleCapabilities[$moduleSlug] ?? null;
                if (! is_array($module)
                    || ! is_string($moduleGrant)
                    || ! is_string($module['description'] ?? null)) {
                    throw new LogicException("AlignEx entitlement module '$moduleSlug' is missing its description or module grant.");
                }

                $capabilities = [$this->capability($moduleGrant, $module['description'])];
                foreach ((array) ($module['features'] ?? []) as $featureKey => $description) {
                    $featureGrant = $featureCapabilities[$featureKey] ?? null;
                    if (! is_string($featureGrant) || ! is_string($description)) {
                        throw new LogicException("AlignEx feature '$featureKey' is missing its description or stable grant key.");
                    }

                    $capabilities[] = $this->capability($featureGrant, $description);
                }

                foreach ($capabilities as $capability) {
                    if (isset($seenCapabilities[$capability['key']])) {
                        throw new LogicException("Duplicate AlignEx entitlement capability '{$capability['key']}'.");
                    }
                    $seenCapabilities[$capability['key']] = true;
                }

                $packageModules[] = ['key' => $moduleSlug, 'capabilities' => $capabilities];
            }
            $packages[] = ['key' => $packageKey, 'modules' => $packageModules];
        }

        $limits = [];
        foreach ($limitCapabilities as $key => $definition) {
            if (! is_string($key)
                || ! is_array($definition)
                || ! is_string($definition['unit'] ?? null)
                || ! is_string($definition['scope'] ?? null)
                || ! is_string($definition['description'] ?? null)) {
                throw new LogicException('AlignEx limit capabilities require a stable key, unit, scope, and description.');
            }
            if (isset($seenCapabilities[$key])) {
                throw new LogicException("Duplicate AlignEx entitlement capability '$key'.");
            }
            $seenCapabilities[$key] = true;
            $limits[] = [
                'key' => $key,
                'type' => 'limit',
                'unit' => $definition['unit'],
                'scope' => $definition['scope'],
                'description' => $definition['description'],
            ];
            if (isset($definition['period'])) {
                $period = $definition['period'];
                if (! is_array($period)
                    || ! is_string($period['unit'] ?? null)
                    || ! is_string($period['reset'] ?? null)
                    || ! is_string($period['time_zone'] ?? null)) {
                    throw new LogicException("AlignEx limit '$key' has an invalid reset period.");
                }
                $limits[array_key_last($limits)]['period'] = $period;
            }
        }

        $packages[] = ['key' => 'subscription-limits', 'modules' => [[
            'key' => 'subscription-limits',
            'capabilities' => $limits,
        ]]];

        return [
            'schema_version' => (int) config('entitlement_framework.schema_version', 1),
            'product_code' => strtoupper((string) config('entitlement_framework.product_code', 'ALIGNEX')),
            'catalog_revision' => (int) config('entitlement_framework.catalog_revision', 1),
            'packages' => $packages,
            'plans' => [],
        ];
    }

    /**
     * @return array{key: string, type: string, description: string}
     */
    private function capability(string $key, string $description): array
    {
        if (! preg_match('/^[a-z][a-z0-9_.-]{0,127}$/D', $key) || strlen($description) > 500) {
            throw new LogicException("Invalid AlignEx entitlement capability '$key'.");
        }

        return ['key' => $key, 'type' => 'capability', 'description' => $description];
    }
}
