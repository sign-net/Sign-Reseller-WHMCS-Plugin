<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Usage;

/**
 * What the plugin keeps of one portal's use: Sign.net's last word on it, and what of it is charged as extra.
 */
final class PortalUse
{
    public function __construct(
        public readonly string $tenantId,
        public readonly UsageReading $reading,
        public readonly ExtraCharges $extra,
    ) {
    }

    /**
     * @param array<string, mixed> $row A row of the usage table.
     *
     * @return self|null Null when the row cannot be read.
     */
    public static function fromRow(array $row): ?self
    {
        $reading = json_decode((string) $row['reading'], true);
        $extra = json_decode((string) $row['extra'], true);
        if (!is_array($reading) || !is_array($extra)) {
            return null;
        }
        try {
            return new self(
                (string) $row['tenant_id'],
                UsageReading::fromArray($reading),
                ExtraCharges::fromArray($extra),
            );
        } catch (\UnexpectedValueException) {
            return null;
        }
    }

    /** @return array<string, string> */
    public function toRow(): array
    {
        return [
            'tenant_id' => $this->tenantId,
            'reading' => (string) json_encode($this->reading->toArray()),
            'extra' => (string) json_encode($this->extra->toArray()),
        ];
    }

    public function toldFor(string $month): self
    {
        return new self($this->tenantId, $this->reading, $this->extra->toldFor($month));
    }

    /**
     * Once the portal is deleted.
     */
    public function ofGonePortal(): self
    {
        return new self($this->tenantId, $this->reading, $this->extra->withNothingHeld());
    }
}
