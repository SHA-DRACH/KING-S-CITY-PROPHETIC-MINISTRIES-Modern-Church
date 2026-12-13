<?php
class Member extends Model
{
    protected static string $table = 'members';

    /** Titles and suffixes people type that are often not part of the saved name. */
    private const NAME_EXTRAS = ['jr', 'junior', 'sr', 'senior', 'ii', 'iii', 'iv', 'mr', 'mrs', 'ms', 'miss', 'dr', 'rev', 'pastor', 'bro', 'brother', 'sis', 'sister'];

    private const GENDERS = ['male' => 'Male', 'female' => 'Female'];
    private const MARITAL = ['single' => 'Single', 'married' => 'Married', 'widowed' => 'Widowed', 'divorced' => 'Divorced', 'separated' => 'Separated'];

    /**
     * Form fields, shared by the admin form and the shared-link form.
     * $viaLink leaves out what only the office should set (status, internal notes).
     * $onlyDepartments ([id => name]) limits the department choice and makes it required.
     */
    public static function fields(bool $viaLink = false, array $onlyDepartments = []): array
    {
        $departments = fn() => $onlyDepartments ?: array_column(
            $viaLink ? DB::all("SELECT id, name FROM departments WHERE status = 'active' ORDER BY sort_order, name") : Department::options(),
            'name', 'id'
        );
        // Through a shared link, parents are entered by ID only: the link must not reveal existing members.
        $parent = ['max' => 200, 'col' => 6] + ($viaLink
            ? ['placeholder' => 'e.g. KCPM-0001', 'help' => 'Membership ID. Register the parent first.']
            : ['placeholder' => 'Type a name or member ID…', 'datalist' => fn() => self::parentChoices()]);
        $fields = [
            'h_personal'     => ['type' => 'heading', 'label' => 'Personal Information'],
            'photo'          => ['label' => 'Profile Photo', 'type' => 'file', 'upload' => 'image', 'dir' => 'profiles'],
            'first_name'     => ['label' => 'First Name', 'required' => true, 'max' => 80, 'col' => 4],
            'middle_name'    => ['label' => 'Middle Name', 'max' => 80, 'col' => 4],
            'last_name'      => ['label' => 'Last Name', 'required' => true, 'max' => 80, 'col' => 4],
            'gender'         => ['label' => 'Gender', 'type' => 'select', 'required' => true, 'placeholder_option' => 'Choose…', 'options' => self::GENDERS, 'col' => 4],
            'date_of_birth'  => ['label' => 'Date of Birth', 'type' => 'date', 'col' => 4],
            'marital_status' => ['label' => 'Marital Status', 'type' => 'select', 'placeholder_option' => 'Choose…', 'options' => self::MARITAL, 'col' => 4],
            'nationality'    => ['label' => 'Nationality', 'max' => 80, 'col' => 6],
            'occupation'     => ['label' => 'Occupation', 'max' => 120, 'col' => 6],

            'h_family'       => ['type' => 'heading', 'label' => 'Department & Family'],
            'department_id'  => ['label' => 'Department', 'type' => 'select', 'options' => $departments]
                + ($onlyDepartments ? ['required' => true, 'placeholder_option' => count($onlyDepartments) > 1 ? 'Choose…' : ''] : ['placeholder_option' => 'Not in a department yet']),
            'parent_no'      => ['label' => 'Parent / Guardian (for a child)', 'default' => $viaLink ? '' : self::parentDefault()] + $parent,
            'parent2_no'     => ['label' => 'Second Parent (optional)'] + $parent,

            'h_contact'      => ['type' => 'heading', 'label' => 'Contact Details'],
            'phone'          => ['label' => 'Phone', 'type' => 'tel', 'max' => 40, 'col' => 4, 'help' => 'Required, unless a parent is given above.'],
            'alt_phone'      => ['label' => 'Other Phone / WhatsApp', 'type' => 'tel', 'max' => 40, 'col' => 4],
            'email'          => ['label' => 'Email', 'type' => 'email', 'max' => 190, 'col' => 4],
            'address'        => ['label' => 'Home Address', 'max' => 255, 'col' => 8, 'help' => 'Required, unless a parent is given above.'],
            'city'           => ['label' => 'City / Community', 'max' => 120, 'col' => 4],

            'h_emergency'            => ['type' => 'heading', 'label' => 'Emergency Contact'],
            'emergency_name'         => ['label' => 'Name', 'max' => 120, 'col' => 4],
            'emergency_relationship' => ['label' => 'Relationship', 'max' => 80, 'col' => 4],
            'emergency_phone'        => ['label' => 'Phone', 'type' => 'tel', 'max' => 40, 'col' => 4],

            'h_church'        => ['type' => 'heading', 'label' => 'Church Information'],
            'date_joined'     => ['label' => 'Date Joined', 'type' => 'date', 'default' => date('Y-m-d'), 'col' => 4],
            'previous_church' => ['label' => 'Previous Church', 'max' => 160, 'col' => 8],
            'is_born_again'   => ['label' => 'Born Again', 'type' => 'checkbox', 'col' => 4],
            'is_baptized'     => ['label' => 'Baptized in Water', 'type' => 'checkbox', 'col' => 4],
            'baptism_date'    => ['label' => 'Baptism Date', 'type' => 'date', 'col' => 4],
        ];
        if (!$viaLink) {
            // Lists existing members, so it is never offered on the shared link.
            $picker = ['children' => ['type' => 'custom', 'perm' => 'members.edit', 'render' => fn() => self::childrenPicker($departments())]];
            $at = array_search('parent2_no', array_keys($fields), true) + 1;
            $fields = array_slice($fields, 0, $at, true) + $picker + array_slice($fields, $at, null, true);
            $fields['status'] = ['label' => 'Membership Status', 'type' => 'select', 'required' => true, 'options' => MEMBER_STATUSES, 'default' => 'active', 'col' => 4];
            $fields['notes'] = ['label' => 'Internal Notes', 'type' => 'textarea', 'rows' => 2, 'col' => 8, 'max' => 5000];
        }
        return $fields;
    }

    /** Checks that span fields, plus photo optimisation. Throws ValidationError. */
    public static function prepare(array $data, ?array $existing = null): array
    {
        $errors = [];
        foreach (['date_of_birth' => 'Date of birth', 'date_joined' => 'Date joined', 'baptism_date' => 'Baptism date'] as $key => $label) {
            if (!empty($data[$key]) && $data[$key] > date('Y-m-d')) {
                $errors[$key] = "$label cannot be in the future.";
            }
        }
        if (!empty($data['date_of_birth'])) {
            $duplicate = DB::value(
                'SELECT member_no FROM members WHERE first_name = ? AND last_name = ? AND date_of_birth = ? AND id <> ?',
                [$data['first_name'], $data['last_name'], $data['date_of_birth'], (int) ($existing['id'] ?? 0)]
            );
            if ($duplicate) {
                $errors['first_name'] = "This person is already registered ($duplicate).";
            }
        }
        // Parents are typed as a membership ID; store the matching member instead.
        $id = (int) ($existing['id'] ?? 0);
        $parents = [];
        foreach (['parent_no' => 'parent_id', 'parent2_no' => 'parent2_id'] as $field => $column) {
            $typed = $data[$field] ?? null;
            unset($data[$field]);
            $data[$column] = null;
            if ($typed === null) {
                continue;
            }
            $parent = self::findByNumber($typed);
            if (!$parent) {
                $errors[$field] = 'No member has this ID. Check it, or register the parent first.';
            } elseif ($id && ((int) $parent['id'] === $id || self::isAncestor($id, $parent))) {
                $errors[$field] = 'A member cannot be under themselves or one of their own children.';
            } elseif (isset($parents[$parent['id']])) {
                $errors[$field] = 'This is the same person as the first parent.';
            } elseif (!empty($data['date_of_birth']) && $parent['date_of_birth'] && $parent['date_of_birth'] >= $data['date_of_birth']) {
                $errors[$field] = 'The parent must be older than the child. Check both dates of birth.';
            } else {
                $data[$column] = (int) $parent['id'];
                $parents[$parent['id']] = $parent;
            }
        }
        if (!$data['parent_id'] && $data['parent2_id']) { // only the second box was filled in
            [$data['parent_id'], $data['parent2_id']] = [$data['parent2_id'], null];
        }
        // A child without their own contact details uses the first parent's.
        $first = reset($parents) ?: [];
        foreach (['phone' => 'Phone', 'address' => 'Home Address'] as $key => $label) {
            $data[$key] = $data[$key] ?? $first[$key] ?? null;
            if ($data[$key] === null && !isset($errors['parent_no']) && !isset($errors['parent2_no'])) {
                $errors[$key] = "$label is required, unless a parent is given.";
            }
        }

        if ($errors) {
            Upload::delete($data['photo'] ?? null);
            throw new ValidationError($errors);
        }

        // Keep a small upright copy instead of the full phone photo. Re-encoding also drops GPS data.
        if (!empty($data['photo'])) {
            $small = Image::thumbnail($data['photo'], 800, 'profiles')['thumb'];
            if ($small) {
                Upload::delete($data['photo']);
                $data['photo'] = $small;
            }
        }
        return $data;
    }

    /** Insert a member and return the new membership ID. */
    public static function register(array $data): string
    {
        return self::assignNumber(self::create($data));
    }

    public static function assignNumber(int $id): string
    {
        $no = sprintf('KCPM-%04d', $id);
        self::updateById($id, ['member_no' => $no]);
        return $no;
    }

    /** Find a member from "KCPM-0001", "KCPM-0001 – Jane Doe" or just "1". */
    public static function findByNumber(string $typed): ?array
    {
        return preg_match('/^\s*(?:KCPM-)?0*(\d{1,9})\b/i', $typed, $m) ? self::findBy('member_no', sprintf('KCPM-%04d', $m[1])) : null;
    }

    /** Is member $id a parent, grandparent… of $member? Prevents family loops. */
    private static function isAncestor(int $id, array $member): bool
    {
        $queue = [$member];
        $seen = [];
        while ($m = array_shift($queue)) {
            foreach (array_filter([$m['parent_id'], $m['parent2_id']]) as $pid) {
                if ((int) $pid === $id) {
                    return true;
                }
                if (!isset($seen[$pid])) {
                    $seen[$pid] = true;
                    $queue[] = self::find((int) $pid);
                }
            }
        }
        return false;
    }

    /** SQL for "KCPM-0001 – Jane Doe", the form parents are shown and typed in. */
    public static function tagSql(string $alias): string
    {
        return "CONCAT($alias.member_no, ' – ', $alias.first_name, ' ', $alias.last_name)";
    }

    /** Suggestions for the parent fields (only the departments this user may see). */
    private static function parentChoices(): array
    {
        $ids = user_department_ids() ?: [0];
        $where = has_all_department_access() ? '1' : 'm.department_id IN (' . implode(',', $ids) . ')';
        return array_column(DB::all('SELECT ' . self::tagSql('m') . " AS tag FROM members m WHERE $where ORDER BY m.first_name, m.last_name"), 'tag');
    }

    /** Parent prefilled by the "Add Child" button (?parent=ID). */
    private static function parentDefault(): string
    {
        $m = query_int('parent') ? self::find(query_int('parent')) : null;
        return $m && can_access_department($m['department_id'] === null ? null : (int) $m['department_id'])
            ? $m['member_no'] . ' – ' . $m['first_name'] . ' ' . $m['last_name'] : '';
    }

    private static function childrenPicker(array $departments): string
    {
        $options = '<option value="">Choose a department to see its members…</option>';
        foreach ($departments + (has_all_department_access() ? [0 => 'Not in a department'] : []) as $id => $name) {
            $options .= '<option value="' . (int) $id . '">' . e($name) . '</option>';
        }
        return '<div class="col-12" data-child-picker="' . e(url('admin/member-children.php')) . '">'
            . '<label class="form-label" for="childDept">Children of this member</label>'
            . '<div class="check-grid mb-2" data-child-selected></div>'
            . '<div class="row g-2"><div class="col-md-6"><select class="form-select" id="childDept">' . $options . '</select></div>'
            . '<div class="col-md-6"><input type="search" class="form-control" data-child-filter placeholder="Filter by name or ID…" aria-label="Filter this department" hidden></div></div>'
            . '<div class="child-results" data-child-results aria-live="polite"></div>'
            . '<div class="form-text">Already registered? Choose their department and tick them. They will be placed under this member.</div>'
            . '<div class="invalid-feedback" data-error-for="children"></div></div>';
    }

    /**
     * Check the children ticked for a parent ($parent = the parent's new data, with 'id' when editing).
     * Returns the child rows; throws ValidationError.
     */
    public static function checkChildren(array $ids, array $parent): array
    {
        $id = (int) ($parent['id'] ?? 0);
        $children = [];
        foreach (array_unique(array_map('intval', $ids)) as $childId) {
            $c = self::find($childId);
            if (!$c || !can_access_department($c['department_id'] === null ? null : (int) $c['department_id'])) {
                throw new ValidationError(['children' => 'One of the chosen children was not found. Please choose again.']);
            }
            $name = self::fullName($c);
            $linked = $id && in_array($id, [(int) $c['parent_id'], (int) $c['parent2_id']], true);
            $error = match (true) {
                $childId === $id || self::isAncestor($childId, $parent) => "$name cannot be a child of this member, because they are the same person or an ancestor.",
                !$linked && $c['parent_id'] && $c['parent2_id'] => "$name already has two parents.",
                !empty($parent['date_of_birth']) && $c['date_of_birth'] && $parent['date_of_birth'] >= $c['date_of_birth'] => "$name is not younger than this member. Check both dates of birth.",
                default => null,
            };
            if ($error) {
                throw new ValidationError(['children' => $error]);
            }
            $children[$childId] = $c;
        }
        return $children;
    }

    /** Put $children under $parentId, and take out those in $removeIds. */
    public static function syncChildren(int $parentId, array $children, array $removeIds): void
    {
        foreach ($children as $c) {
            if (!in_array($parentId, [(int) $c['parent_id'], (int) $c['parent2_id']], true)) {
                self::updateById((int) $c['id'], [$c['parent_id'] ? 'parent2_id' : 'parent_id' => $parentId]);
            }
        }
        foreach (array_diff(array_map('intval', $removeIds), array_keys($children)) as $childId) {
            $c = self::find($childId);
            if (!$c || !can_access_department($c['department_id'] === null ? null : (int) $c['department_id'])) {
                continue;
            }
            $left = array_values(array_filter([$c['parent_id'], $c['parent2_id']], fn($p) => $p && (int) $p !== $parentId));
            self::updateById($childId, ['parent_id' => $left[0] ?? null, 'parent2_id' => $left[1] ?? null]);
        }
    }

    /** The words of a name search, without titles and suffixes such as "Jr" (unless nothing else was typed). */
    public static function searchWords(string $q): array
    {
        $words = preg_split('/[\s,.]+/u', $q, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        return array_values(array_filter($words, fn($w) => !in_array(mb_strtolower($w), self::NAME_EXTRAS, true))) ?: $words;
    }

    /**
     * [SQL condition, params] for a member search: a full ID, or the words of a name in any order.
     * With three or more words, the first and last are enough, so a middle name that was not saved still finds the person.
     * $partialId also matches part of an ID (staff only: it can list everyone).
     */
    public static function searchSql(string $q, string $alias, bool $partialId): array
    {
        if (preg_match('/^(?:KCPM-)?0*(\d{1,9})$/i', trim($q), $m)) {
            return ["$alias.member_no = ?", [sprintf('KCPM-%04d', $m[1])]];
        }
        $like = fn(string $s) => '%' . addcslashes($s, '%_\\') . '%';
        $name = "CONCAT_WS(' ', $alias.first_name, $alias.middle_name, $alias.last_name) LIKE ?";
        $words = self::searchWords($q);
        if (!$words) {
            return ['0', []];
        }
        $sets = count($words) > 2 ? [$words, [$words[0], end($words)]] : [$words];
        $where = $params = [];
        foreach ($sets as $set) {
            $where[] = '(' . implode(' AND ', array_fill(0, count($set), $name)) . ')';
            array_push($params, ...array_map($like, $set));
        }
        if ($partialId) {
            $where[] = "$alias.member_no LIKE ?";
            $params[] = $like(trim($q));
        }
        return ['(' . implode(' OR ', $where) . ')', $params];
    }

    /**
     * Find members by full ID, or by name with the words in any order.
     * $public leaves out children, anyone who may be one, and members who are not active.
     */
    public static function search(string $q, bool $public, int $limit): array
    {
        [$where, $params] = self::searchSql($q, 'm', !$public);
        if ($public) {
            $where .= " AND m.status = 'active' AND (m.date_of_birth <= ? OR (m.date_of_birth IS NULL AND m.parent_id IS NULL
                AND COALESCE(d.name, '') NOT LIKE '%child%' AND COALESCE(d.name, '') NOT LIKE '%youth%'))";
            $params[] = date('Y-m-d', strtotime('-18 years'));
        }
        return DB::all("SELECT m.*, d.name AS department_name FROM members m LEFT JOIN departments d ON d.id = m.department_id
            WHERE $where ORDER BY m.first_name, m.last_name LIMIT $limit", $params);
    }

    public static function children(int $id): array
    {
        return DB::all('SELECT * FROM members WHERE parent_id = ? OR parent2_id = ? ORDER BY date_of_birth IS NULL, date_of_birth, first_name', [$id, $id]);
    }

    /** Excel / CSV download buttons; $params go to admin/member-export.php. */
    public static function downloadButtons(array $params, string $label): string
    {
        $link = fn(string $format) => e(url('admin/member-export.php?' . http_build_query($params + ['format' => $format])));
        return '<div class="d-flex flex-wrap align-items-center gap-2 mb-3"><span class="small text-muted">' . e($label) . ':</span>'
            . '<a class="btn btn-sm btn-light" href="' . $link('xlsx') . '"><i class="fa-solid fa-file-excel text-success"></i> Excel</a>'
            . '<a class="btn btn-sm btn-light" href="' . $link('csv') . '"><i class="fa-solid fa-file-csv"></i> CSV</a></div>';
    }

    public static function fullName(array $m): string
    {
        return implode(' ', array_filter([$m['first_name'], $m['middle_name'], $m['last_name']]));
    }

    public static function photo(array $m, string $class = ''): string
    {
        return $m['photo']
            ? '<img class="member-photo ' . e($class) . '" src="' . e(media_url($m['photo'])) . '" alt="" loading="lazy">'
            : '<span class="member-photo ' . e($class) . '" aria-hidden="true">' . e(initials($m['first_name'] . ' ' . $m['last_name'])) . '</span>';
    }

    /** Human label for a stored select value. */
    public static function label(string $field, ?string $value): string
    {
        return ['gender' => self::GENDERS, 'marital_status' => self::MARITAL][$field][$value ?? ''] ?? '';
    }
}
