<?php
/** Secret links that let a staff member without an account register members. */
class MemberLink extends Model
{
    protected static string $table = 'member_links';

    /** Link rows with usage, departments and assignee; append WHERE / ORDER BY. */
    public const SELECT = 'SELECT t.*, t.staff_name AS name, u.status AS assignee_status,
        (SELECT COUNT(*) FROM members m WHERE m.link_id = t.id) AS used,
        (SELECT GROUP_CONCAT(d.id ORDER BY d.sort_order, d.name) FROM member_link_departments ld JOIN departments d ON d.id = ld.department_id WHERE ld.link_id = t.id) AS departments,
        (SELECT GROUP_CONCAT(d.name ORDER BY d.sort_order, d.name SEPARATOR ", ") FROM member_link_departments ld JOIN departments d ON d.id = ld.department_id WHERE ld.link_id = t.id) AS department_names
        FROM member_links t LEFT JOIN users u ON u.id = t.assigned_to';

    public static function path(string $token): string
    {
        return 'register-member.php?t=' . $token;
    }

    /** Why a link cannot be used: 'disabled', 'expired', 'full', or 'active' when it can. */
    public static function state(array $link): string
    {
        return match (true) {
            $link['status'] !== 'active' => 'disabled',
            $link['assigned_to'] && $link['assignee_status'] !== 'active' => 'disabled', // the staff account was disabled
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
        $link = DB::one(self::SELECT . ' WHERE t.token = ?', [$token]);
        return $link && self::state($link) === 'active' ? $link : null;
    }

    /** Links assigned to a staff account, for their dashboard. A full link stays, so its list can still be downloaded. */
    public static function assignedTo(int $userId): array
    {
        return array_filter(DB::all(self::SELECT . ' WHERE t.assigned_to = ? ORDER BY t.id DESC', [$userId]), fn($l) => in_array(self::state($l), ['active', 'full'], true));
    }

    /** Departments this link is limited to, [id => name]; empty = any. */
    public static function departments(int $linkId): array
    {
        return array_column(DB::all('SELECT d.id, d.name FROM member_link_departments ld JOIN departments d ON d.id = ld.department_id WHERE ld.link_id = ? ORDER BY d.sort_order, d.name', [$linkId]), 'name', 'id');
    }

    public static function syncDepartments(int $linkId, array $ids): void
    {
        DB::delete('member_link_departments', 'link_id = ?', [$linkId]);
        foreach ($ids as $id) {
            DB::insert('member_link_departments', ['link_id' => $linkId, 'department_id' => $id]);
        }
    }

    /** The URL with copy and WhatsApp buttons. */
    public static function shareHtml(array $link): string
    {
        $url = url(self::path($link['token']));
        $text = 'Please use this link to register members of ' . setting('church_name')
            . ($link['department_names'] ? ' (' . $link['department_names'] . ')' : '') . ': ' . $url;
        return '<div class="member-link"><input class="form-control form-control-sm" readonly value="' . e($url) . '" aria-label="Registration link" onfocus="this.select()">'
            . '<button type="button" class="btn-icon" data-copy="' . e($url) . '" title="Copy link" aria-label="Copy link"><i class="fa-regular fa-copy"></i></button>'
            . '<a class="btn-icon" href="https://wa.me/?text=' . e(rawurlencode($text)) . '" target="_blank" rel="noopener" title="Share on WhatsApp" aria-label="Share on WhatsApp"><i class="fa-brands fa-whatsapp"></i></a></div>';
    }
}
