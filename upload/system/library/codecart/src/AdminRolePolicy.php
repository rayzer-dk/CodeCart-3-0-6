<?php
namespace CodeCart\Core;

/** Guard account and role mutations at the model boundary, including delegated admin roles. */
final class AdminRolePolicy {
    private $db;
    private $user;
    private ?array $actor = null;
    private ?int $rootGroup = null;

    public function __construct($registry) {
        $this->db = $registry->get('db');
        $this->user = $registry->get('user');
    }

    private function actor(): array {
        if ($this->actor !== null) { return $this->actor; }
        $this->actor = array();
        if (!$this->user || !$this->user->isLogged()) { return $this->actor; }
        $q = $this->db->query("SELECT u.user_group_id, ug.permission FROM `" . DB_PREFIX . "user` u INNER JOIN `" . DB_PREFIX . "user_group` ug ON ug.user_group_id = u.user_group_id WHERE u.user_id = '" . (int)$this->user->getId() . "' AND u.status = '1'");
        if ($q->num_rows && (int)$q->row['user_group_id'] === (int)$this->user->getGroupId()) {
            $permission = json_decode((string)$q->row['permission'], true);
            if (is_array($permission)) { $this->actor = array('group'=>(int)$q->row['user_group_id'], 'permission'=>$permission); }
        }
        return $this->actor;
    }

    // Match the installer/migration root-group contract; legacy stores may move user 1.
    private function rootGroup(): int {
        if ($this->rootGroup === null) {
            $q = $this->db->query("SELECT user_group_id FROM `" . DB_PREFIX . "user` WHERE user_id = '1' LIMIT 1");
            $this->rootGroup = $q->num_rows && (int)$q->row['user_group_id'] > 0 ? (int)$q->row['user_group_id'] : 1;
        }
        return $this->rootGroup;
    }

    private function has(array $permission, string $kind, string $route): bool {
        return isset($permission[$kind]) && is_array($permission[$kind]) && in_array($route, $permission[$kind], true);
    }

    private function allows(string $route): bool {
        $permission = $this->actor()['permission'] ?? array();
        return $this->has($permission, 'access', $route) && $this->has($permission, 'modify', $route);
    }

    private function root(): bool {
        return ($this->actor()['group'] ?? 0) === $this->rootGroup()
            && $this->allows('user/user') && $this->allows('user/user_permission');
    }

    private function groupPermissions(int $group): ?array {
        if ($group < 1) { return null; }
        $q = $this->db->query("SELECT permission FROM `" . DB_PREFIX . "user_group` WHERE user_group_id = '" . $group . "' LIMIT 1");
        if (!$q->num_rows) { return null; }
        $raw = (string)$q->row['permission'];
        $permissions = $raw === '' ? array() : json_decode($raw, true);
        return is_array($permissions) ? $permissions : null;
    }

    private function subordinate(array $permissions): bool {
        // Delegated administrators cannot take over or create another privileged
        // administrator, nor grant permissions they do not themselves possess.
        if ($this->has($permissions, 'modify', 'user/user') || $this->has($permissions, 'modify', 'user/user_permission')) { return false; }
        $mine = $this->actor()['permission'] ?? array();
        foreach ($permissions as $kind => $routes) {
            if ($kind === 'hiden') { continue; } // legacy cosmetic menu visibility
            if (!in_array($kind, array('access','modify'), true) || !is_array($routes)) { return false; }
            foreach ($routes as $route) {
                if (!is_string($route) || !$this->has($mine, $kind, $route)) { return false; }
            }
        }
        return true;
    }

    private function manageableGroup(int $group): bool {
        $permissions = $this->groupPermissions($group);
        return $permissions !== null && ($this->root() || ($group !== $this->rootGroup() && $this->subordinate($permissions)));
    }

    private function target(int $id): array {
        $q = $this->db->query("SELECT user_id, user_group_id, status FROM `" . DB_PREFIX . "user` WHERE user_id = '" . $id . "' LIMIT 1");
        return $q->num_rows ? $q->row : array();
    }

    private function removable(array $target): bool {
        if ((int)$target['user_id'] === 1 || (int)$target['user_id'] === (int)$this->user->getId()) { return false; }
        if ((int)$target['user_group_id'] !== $this->rootGroup() || !(int)$target['status']) { return true; }
        $q = $this->db->query("SELECT COUNT(*) AS total FROM `" . DB_PREFIX . "user` WHERE user_group_id = '" . $this->rootGroup() . "' AND status = '1'");
        return (int)$q->row['total'] > 1;
    }

    public function canSaveUser(int $id, array $data): bool {
        if (!$this->actor() || !isset($data['user_group_id'], $data['status'])) { return false; }
        $group = (int)$data['user_group_id'];
        $status = (int)$data['status'];
        if (!in_array($status, array(0,1), true)) { return false; }
        $target = $id > 0 ? $this->target($id) : array();
        if ($id > 0 && !$target) { return false; }
        if ($id > 0 && $id === (int)$this->user->getId()) {
            // Profile changes remain available; self-demotion/disable is not a profile operation.
            return $group === (int)$target['user_group_id'] && $status === 1;
        }
        if (!$this->allows('user/user') || !$this->manageableGroup($group)) { return false; }
        if ($id === 0) { return $this->allows('user/user_permission'); }
        if (!$this->manageableGroup((int)$target['user_group_id'])) { return false; }
        if ($group !== (int)$target['user_group_id'] && !$this->allows('user/user_permission')) { return false; }
        if ((int)$target['user_id'] === 1 && ($group !== $this->rootGroup() || $status !== 1)) { return false; }
        if ((int)$target['status'] && (!$status || $group !== (int)$target['user_group_id']) && !$this->removable($target)) { return false; }
        return true;
    }

    public function canDeleteUser(int $id): bool {
        if (!$this->allows('user/user')) { return false; }
        $target = $this->target($id);
        return $target && $this->manageableGroup((int)$target['user_group_id']) && $this->removable($target);
    }

    public function canSaveGroup(int $id, array $permissions): bool {
        if (!$this->allows('user/user_permission') || ($id > 0 && !$this->manageableGroup($id))) { return false; }
        if ($id === $this->rootGroup()) {
            foreach (array('access','modify') as $kind) {
                if (!$this->has($permissions, $kind, 'user/user') || !$this->has($permissions, $kind, 'user/user_permission')) { return false; }
            }
        }
        return $this->root() || $this->subordinate($permissions);
    }

    public function canDeleteGroup(int $id): bool {
        if (!$this->allows('user/user_permission') || $id === $this->rootGroup() || !$this->manageableGroup($id)) { return false; }
        $q = $this->db->query("SELECT COUNT(*) AS total FROM `" . DB_PREFIX . "user` WHERE user_group_id = '" . $id . "'");
        return (int)$q->row['total'] === 0;
    }

    /** Serialize validation and mutation so concurrent requests cannot remove the last administrator. */
    public function mutate(callable $operation) {
        $lock = 'cc_admin_roles_' . substr(hash('sha256', DB_DATABASE . '|' . DB_PREFIX), 0, 32);
        $q = $this->db->query("SELECT GET_LOCK('" . $lock . "', 0) AS acquired");
        if (empty($q->row['acquired'])) { throw new \RuntimeException('Administrator role maintenance is busy.'); }
        try {
            $this->actor = null;
            $this->rootGroup = null;
            return $operation($this);
        } finally {
            $this->db->query("SELECT RELEASE_LOCK('" . $lock . "')");
        }
    }
}
