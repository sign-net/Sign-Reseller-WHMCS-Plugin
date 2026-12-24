<?php

declare(strict_types=1);

namespace SignNet\Whmcs\Provisioning;

/**
 * The product's Module Settings, in the order ConfigOptions() declares them. New settings are
 * only ever appended, because WHMCS stores them by position.
 */
final class ProductSettings
{
    public const OVER_ALLOWANCE_HOLD = 'hold';
    public const OVER_ALLOWANCE_AUTO = 'auto';

    public const TERMINATE_ON_CANCELLATION_REQUEST = 'cancel_requests';
    public const TERMINATE_ALWAYS = 'always';
    public const TERMINATE_NEVER = 'never';

    public const USAGE_HIDDEN = 'hidden';
    public const USAGE_SHOWN = 'shown';
    public const USAGE_CHARGED = 'charged';

    public const PEOPLE_HIDDEN = 'hidden';
    public const PEOPLE_WITHIN_SEATS = 'within_seats';
    public const PEOPLE_ANY_NUMBER = 'any_number';

    public const BRANDING_HIDDEN = 'hidden';
    public const BRANDING_SHOWN = 'shown';

    /** The choices of each setting, as key => label. The first is what a product with nothing stored has. */
    public const OVER_ALLOWANCE_CHOICES = [
        self::OVER_ALLOWANCE_HOLD => 'Hold for approval',
        self::OVER_ALLOWANCE_AUTO => 'Confirm automatically',
    ];

    public const TERMINATION_CHOICES = [
        self::TERMINATE_ON_CANCELLATION_REQUEST => 'Only after a cancellation request',
        self::TERMINATE_ALWAYS => 'Always',
        self::TERMINATE_NEVER => 'Never',
    ];

    public const USAGE_CHOICES = [
        self::USAGE_HIDDEN => 'Not shown to customers',
        self::USAGE_SHOWN => 'Shown to customers',
        self::USAGE_CHARGED => 'Shown to customers, and extra use counted for charging',
    ];

    public const PEOPLE_CHOICES = [
        self::PEOPLE_HIDDEN => 'Not shown to customers',
        self::PEOPLE_WITHIN_SEATS => 'Customers can add people while they have seats free',
        self::PEOPLE_ANY_NUMBER => 'Customers can add any number of people',
    ];

    public const BRANDING_CHOICES = [
        self::BRANDING_HIDDEN => 'Not shown to customers',
        self::BRANDING_SHOWN => 'Customers can change them',
    ];

    /**
     * @param string|null $packageId The Sign.net package the product sells; null when none is set.
     * @param string $overAllowance What happens to an order that would take the reseller past its allowance.
     * @param string $termination When Terminate may delete the portal, whoever runs it.
     * @param string $usage Whether customers see what their portal used, and whether use past the package is counted
     *     for WHMCS to charge.
     * @param string $people Whether customers manage the people on their portal in WHMCS, and whether they may add
     *     more than their package has seats for.
     * @param string $branding Whether customers change their portal's colours and logos in WHMCS.
     */
    public function __construct(
        public readonly ?string $packageId,
        public readonly string $overAllowance = self::OVER_ALLOWANCE_HOLD,
        public readonly string $termination = self::TERMINATE_ON_CANCELLATION_REQUEST,
        public readonly string $usage = self::USAGE_HIDDEN,
        public readonly string $people = self::PEOPLE_HIDDEN,
        public readonly string $branding = self::BRANDING_HIDDEN,
    ) {
    }

    /**
     * @param array<string, mixed> $params WHMCS module parameters.
     */
    public static function fromParams(array $params): self
    {
        $packageId = trim((string) ($params['configoption1'] ?? ''));
        $choice = static fn (int $position, array $choices): string
            => self::choice($params['configoption' . $position] ?? '', $choices);

        return new self(
            $packageId === '' ? null : $packageId,
            $choice(2, self::OVER_ALLOWANCE_CHOICES),
            $choice(3, self::TERMINATION_CHOICES),
            $choice(4, self::USAGE_CHOICES),
            $choice(5, self::PEOPLE_CHOICES),
            $choice(6, self::BRANDING_CHOICES),
        );
    }

    /**
     * @param array<string, string> $choices Key => label.
     *
     * @return string The key of the choice stored, which a WHMCS may store as its label; of the first when it is
     *     none of them.
     */
    private static function choice(mixed $stored, array $choices): string
    {
        $value = strtolower(trim((string) $stored));
        foreach ($choices as $key => $label) {
            if ($value === $key || $value === strtolower($label)) {
                return $key;
            }
        }

        return (string) array_key_first($choices);
    }

    /**
     * The settings in the positions fromParams() reads them from, as a product stores them.
     *
     * @return array<string, string>
     */
    public function toConfigOptions(): array
    {
        return [
            'configoption1' => $this->packageId ?? '',
            'configoption2' => $this->overAllowance,
            'configoption3' => $this->termination,
            'configoption4' => $this->usage,
            'configoption5' => $this->people,
            'configoption6' => $this->branding,
        ];
    }

    public function showsUsage(): bool
    {
        return $this->usage !== self::USAGE_HIDDEN;
    }

    public function chargesExtraUse(): bool
    {
        return $this->usage === self::USAGE_CHARGED;
    }

    public function letsCustomersManagePeople(): bool
    {
        return $this->people !== self::PEOPLE_HIDDEN;
    }

    /**
     * Whether customers may add only as many people as their package has seats for.
     */
    public function keepsPeopleWithinSeats(): bool
    {
        return $this->people !== self::PEOPLE_ANY_NUMBER;
    }

    public function letsCustomersChangeBranding(): bool
    {
        return $this->branding === self::BRANDING_SHOWN;
    }

    public function confirmsOverAllowance(): bool
    {
        return $this->overAllowance === self::OVER_ALLOWANCE_AUTO;
    }
}
