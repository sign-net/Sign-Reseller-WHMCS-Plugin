<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Usage;

use SignNet\ResellerApi\Model\ItemCode;
use SignNet\Whmcs\Db\Schema;
use SignNet\Whmcs\Support\ErrorText;
use WHMCS\UsageBilling\Contracts\Metrics\MetricInterface;
use WHMCS\UsageBilling\Contracts\Metrics\ProviderInterface;
use WHMCS\UsageBilling\Metrics\Metric;
use WHMCS\UsageBilling\Metrics\Units\WholeNumber;
use WHMCS\UsageBilling\Metrics\Usage;

/**
 * Gives WHMCS's usage billing what each portal used past its package. WHMCS charges for a metric only on a product
 * whose reseller turned it on and gave it a price.
 */
final class UsageMetrics implements ProviderInterface
{
    /**
     * Item code => the metric's system name, its name, and its unit (one, and several). WHMCS keeps a product's
     * prices under the system name, so one never changes.
     */
    private const METRICS = [
        ItemCode::DOCUMENTS => ['extra_documents', 'Extra documents', 'Document', 'Documents'],
        ItemCode::NOTARIZATIONS => ['extra_notarisations', 'Extra notarisations', 'Notarisation', 'Notarisations'],
        ItemCode::SEATS => ['extra_seats', 'Extra seats', 'Seat', 'Seats'],
        ItemCode::TEMPLATES => ['extra_templates', 'Extra templates', 'Template', 'Templates'],
    ];

    /**
     * @param array<string, mixed> $params WHMCS module parameters; those of a server only where usage is asked for.
     */
    public function __construct(private readonly array $params)
    {
    }

    /**
     * @return array<string, MetricInterface> By system name.
     */
    public function metrics(): array
    {
        $metrics = [];
        foreach (self::METRICS as $itemCode => [$systemName, $name, $one, $several]) {
            $metrics[$systemName] = new Metric(
                $systemName,
                $name,
                in_array($itemCode, UsageReading::USED_UP, true)
                    ? MetricInterface::TYPE_PERIOD_MONTH
                    : MetricInterface::TYPE_SNAPSHOT,
                new WholeNumber($several, $one, $several),
            );
        }

        return $metrics;
    }

    /**
     * @return array<string, array<string, MetricInterface>> By tenant id, then system name.
     */
    public function usage(): array
    {
        return $this->guarded(function (): array {
            $reader = $this->reader();
            $reader->refresh(UsageReader::RECENT);

            return array_map([$this, 'metricsOf'], $reader->tellAll());
        }, []);
    }

    /**
     * @param string $tenant The service's username, which is the portal's tenant id.
     *
     * @return array<string, MetricInterface> By system name.
     */
    public function tenantUsage($tenant): array
    {
        return $this->guarded(function () use ($tenant): array {
            $reader = $this->reader();
            $reader->refresh(UsageReader::RECENT);
            $extra = $reader->tellOne($tenant);

            return $extra === null ? $this->metrics() : $this->metricsOf($extra);
        }, $this->metrics());
    }

    private function reader(): UsageReader
    {
        Schema::ensure();

        return new UsageReader((int) ($this->params['serverid'] ?? 0));
    }

    /**
     * @return array<string, MetricInterface>
     */
    private function metricsOf(ExtraCharges $extra): array
    {
        $metrics = $this->metrics();
        foreach (self::METRICS as $itemCode => [$systemName]) {
            $metrics[$systemName] = $metrics[$systemName]->withUsage(new Usage($extra->of($itemCode)));
        }

        return $metrics;
    }

    /**
     * @template T of array
     *
     * @param \Closure(): T $work
     * @param T $fallback
     *
     * @return T
     */
    private function guarded(\Closure $work, array $fallback): array
    {
        try {
            return $work();
        } catch (\Throwable $error) {
            logActivity('Sign.net: usage could not be given to WHMCS: ' . ErrorText::describe($error));

            return $fallback;
        }
    }
}
