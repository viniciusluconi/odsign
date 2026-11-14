<?php

namespace App\Services\Auth;

/** Quem o Google confirmou no login (claims do id_token: sub, e-mail, nome e domínio do Workspace). */
final class GoogleProfile
{
    public function __construct(
        public readonly string $subject,
        public readonly string $email,
        public readonly bool $emailVerified,
        public readonly string $name = '',
        public readonly string $givenName = '',
        public readonly string $familyName = '',
        public readonly ?string $hostedDomain = null,
    ) {}

    /** @param  array<string, mixed>  $claims */
    public static function fromClaims(array $claims): self
    {
        $verified = $claims['email_verified'] ?? false;

        return new self(
            subject: (string) ($claims['sub'] ?? ''),
            email: mb_strtolower(trim((string) ($claims['email'] ?? ''))),
            emailVerified: $verified === true || $verified === 'true',
            name: trim((string) ($claims['name'] ?? '')),
            givenName: trim((string) ($claims['given_name'] ?? '')),
            familyName: trim((string) ($claims['family_name'] ?? '')),
            hostedDomain: isset($claims['hd']) && is_string($claims['hd']) && $claims['hd'] !== '' ? mb_strtolower($claims['hd']) : null,
        );
    }

    /** @return array<string, string|bool|null> para guardar na sessão do fluxo (sem tokens) */
    public function toArray(): array
    {
        return ['sub' => $this->subject, 'email' => $this->email, 'email_verified' => $this->emailVerified, 'name' => $this->name, 'given_name' => $this->givenName, 'family_name' => $this->familyName, 'hd' => $this->hostedDomain];
    }

    /** @param  array<string, mixed>  $data */
    public static function fromArray(array $data): self
    {
        return self::fromClaims($data);
    }
}
