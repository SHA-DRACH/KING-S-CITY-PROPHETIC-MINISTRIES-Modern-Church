<?php
/** Secret links that let a staff member without an account register members. */
class MemberLink extends Model
{
    protected static string $table = 'member_links';

    public static function path(string $token): string
    {
        return 'register-member.php?t=' . $token;
    }

    /** Why a link cannot be used: 'disabled', 'expired', 'full', or 'active' when it can. */
    public static function state(array $link): string
    {
        return match (true) {
            $link['status'] !== 'active' => 'disabled',
            $link['expires_at'] && $link['expires_at'] < date('Y-m-d') => 'expired',
            $link['max_members'] && $link['used'] >= $link['max_members'] => 'full',
            default => 'active',
        };
    }

    /** The link for this token, only while it can still be used. */
    public static function usable(string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{40}$/', $token)) {
            return null;
        }
        $link = DB::one('SELECT l.*, (SELECT COUNT(*) FROM members m WHERE m.link_id = l.id) AS used FROM member_links l WHERE l.token = ?', [$token]);
        return $link && self::state($link) === 'active' ? $link : null;
    }
}
