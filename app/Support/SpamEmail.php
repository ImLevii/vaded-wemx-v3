<?php

namespace App\Support;

use App\Models\User;

/**
 * Detects throwaway and abuse email addresses:
 *  - Gmail dot-stuffing (uf.o.yas.eg.u6.2@gmail.com is just ufoyasegu62@gmail.com)
 *  - disposable inbox providers (config + admin list)
 *  - a Gmail address that is the same inbox as an existing account (dots / +tag / googlemail)
 */
class SpamEmail
{
    public static function enabled(): bool
    {
        return filter_var(settings('block_spam_emails', true), FILTER_VALIDATE_BOOLEAN);
    }

    /** Why the address looks like spam, or null when it looks fine. Does not hit the database. */
    public static function reason(?string $email): ?string
    {
        [$local, $domain] = self::split($email);
        if ($local === null) {
            return null;
        }

        if (in_array($domain, self::blockedDomains(), true) || self::matchesParentDomain($domain)) {
            return 'Disposable or blocked email provider.';
        }

        if (self::isDotInsensitive($domain)) {
            $base = explode('+', $local, 2)[0];
            $dots = substr_count($base, '.');
            $short = count(array_filter(explode('.', $base), fn ($p) => strlen($p) <= 2));

            if ($dots > (int) config('spam-emails.max_gmail_dots', 2)
                || ($dots > 0 && $short > (int) config('spam-emails.max_short_segments', 2))) {
                return 'Gmail address with an unusual dot pattern.';
            }
        }

        return null;
    }

    /** Gmail canonical form: lowercase, no dots, no +tag, googlemail → gmail. Others: lowercase. */
    public static function canonical(?string $email): ?string
    {
        [$local, $domain] = self::split($email);
        if ($local === null) {
            return null;
        }

        if (self::isDotInsensitive($domain)) {
            return str_replace('.', '', explode('+', $local, 2)[0]).'@gmail.com';
        }

        return $local.'@'.$domain;
    }

    /** An existing user (other than $ignoreUserId) whose Gmail inbox is the same as $email. */
    public static function duplicateOf(?string $email, ?int $ignoreUserId = null): ?User
    {
        [$local, $domain] = self::split($email);
        if ($local === null || ! self::isDotInsensitive($domain)) {
            return null;
        }

        $canonical = self::canonical($email);

        return User::query()
            ->where(function ($q) {
                foreach (config('spam-emails.dot_insensitive_domains', []) as $d) {
                    $q->orWhereRaw('LOWER(email) LIKE ?', ['%@'.$d]);
                }
            })
            ->when($ignoreUserId, fn ($q) => $q->where('id', '!=', $ignoreUserId))
            ->get(['id', 'email'])
            ->first(fn (User $u) => self::canonical($u->email) === $canonical);
    }

    /** @return string[] */
    public static function blockedDomains(): array
    {
        $extra = preg_split('/[\s,]+/', strtolower((string) settings('blocked_email_domains', '')), -1, PREG_SPLIT_NO_EMPTY);

        return array_values(array_unique(array_merge(
            array_map('strtolower', config('spam-emails.disposable_domains', [])),
            array_map(fn ($d) => ltrim($d, '@'), $extra),
        )));
    }

    private static function matchesParentDomain(string $domain): bool
    {
        foreach (self::blockedDomains() as $blocked) {
            if (str_ends_with($domain, '.'.$blocked)) {
                return true;
            }
        }

        return false;
    }

    private static function isDotInsensitive(string $domain): bool
    {
        return in_array($domain, config('spam-emails.dot_insensitive_domains', []), true);
    }

    /** @return array{0: ?string, 1: ?string} */
    private static function split(?string $email): array
    {
        $email = strtolower(trim((string) $email));
        $at = strrpos($email, '@');
        if ($at === false || $at === 0 || $at === strlen($email) - 1) {
            return [null, null];
        }

        return [substr($email, 0, $at), substr($email, $at + 1)];
    }
}
