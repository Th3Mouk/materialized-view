<?php

declare(strict_types=1);

namespace Th3Mouk\MaterializedView\Core\Privilege;

use Th3Mouk\MaterializedView\Core\Privilege\Exception\InvalidObjectPrivilege;

final readonly class ObjectPrivilege
{
    public const string PUBLIC_GRANTEE = 'PUBLIC';

    private const string PRIVILEGE_TYPE_PATTERN = '/^[A-Z]+(?: [A-Z]+)*$/';

    private function __construct(
        public string $grantee,
        public string $privilegeType,
        public bool $withGrantOption,
        private bool $publicGrantee,
    ) {
    }

    public static function granted(
        string $grantee,
        string $privilegeType,
        bool $withGrantOption = false,
    ): self {
        $normalizedGrantee = trim($grantee);

        return self::create($normalizedGrantee, $privilegeType, $withGrantOption, self::PUBLIC_GRANTEE === strtoupper($normalizedGrantee));
    }

    private static function create(string $grantee, string $privilegeType, bool $withGrantOption, bool $publicGrantee): self
    {
        $normalizedGrantee = $grantee;

        if ('' === $normalizedGrantee) {
            throw InvalidObjectPrivilege::blankGrantee();
        }

        $normalizedPrivilege = strtoupper(trim($privilegeType));

        if ('' === $normalizedPrivilege) {
            throw InvalidObjectPrivilege::blankPrivilegeType($normalizedGrantee);
        }

        if (1 !== preg_match(self::PRIVILEGE_TYPE_PATTERN, $normalizedPrivilege)) {
            throw InvalidObjectPrivilege::unsupportedPrivilegeType($normalizedGrantee, $normalizedPrivilege);
        }

        return new self(
            grantee: $normalizedGrantee,
            privilegeType: $normalizedPrivilege,
            withGrantOption: $withGrantOption,
            publicGrantee: $publicGrantee,
        );
    }

    public static function fromCatalogRow(
        string $grantee,
        string $privilegeType,
        string $isGrantable,
        ?bool $publicGrantee = null,
    ): self {
        $withGrantOption = 'YES' === strtoupper(trim($isGrantable));

        if (null === $publicGrantee) {
            return self::granted($grantee, $privilegeType, $withGrantOption);
        }

        return self::create(
            grantee: $grantee,
            privilegeType: $privilegeType,
            withGrantOption: $withGrantOption,
            publicGrantee: $publicGrantee,
        );
    }

    public function grantsToPublic(): bool
    {
        return $this->publicGrantee;
    }

    public function equals(self $other): bool
    {
        return $this->grantee === $other->grantee
            && $this->privilegeType === $other->privilegeType
            && $this->withGrantOption === $other->withGrantOption
            && $this->publicGrantee === $other->publicGrantee;
    }
}
