<?php
class ModelUserUser extends Model {
	public function addUser($data) {
		return (new \CodeCart\Core\AdminRolePolicy($this->registry))->mutate(function ($policy) use ($data) {
			if (!$policy->canSaveUser(0, $data)) { throw new \RuntimeException('Administrator role operation denied.'); }
			codecart_ensure_password_column($this->db, 'user');
			$this->db->query("INSERT INTO `" . DB_PREFIX . "user` SET username = '" . $this->db->escape($data['username']) . "', user_group_id = '" . (int)$data['user_group_id'] . "', salt = '', password = '" . $this->db->escape(codecart_password_hash(codecart_password_input($data['password']))) . "', firstname = '" . $this->db->escape($data['firstname']) . "', lastname = '" . $this->db->escape($data['lastname']) . "', email = '" . $this->db->escape($data['email']) . "', image = '" . $this->db->escape($data['image']) . "', status = '" . (int)$data['status'] . "', date_added = NOW()");
	
			return $this->db->getLastId();
		});
	}

	public function editUser($user_id, $data) {
		return (new \CodeCart\Core\AdminRolePolicy($this->registry))->mutate(function ($policy) use ($user_id, $data) {
			if (!$policy->canSaveUser((int)$user_id, $data)) { throw new \RuntimeException('Administrator role operation denied.'); }
			$this->db->query("UPDATE `" . DB_PREFIX . "user` SET username = '" . $this->db->escape($data['username']) . "', user_group_id = '" . (int)$data['user_group_id'] . "', firstname = '" . $this->db->escape($data['firstname']) . "', lastname = '" . $this->db->escape($data['lastname']) . "', email = '" . $this->db->escape($data['email']) . "', image = '" . $this->db->escape($data['image']) . "', status = '" . (int)$data['status'] . "', code = '' WHERE user_id = '" . (int)$user_id . "'");

			if ($data['password']) {
				codecart_ensure_password_column($this->db, 'user');
				$this->db->query("UPDATE `" . DB_PREFIX . "user` SET salt = '', password = '" . $this->db->escape(codecart_password_hash(codecart_password_input($data['password']))) . "' WHERE user_id = '" . (int)$user_id . "'");
			}
		});
	}

	public function editPassword($user_id, $password) {
		codecart_ensure_password_column($this->db, 'user');
		$this->db->query("UPDATE `" . DB_PREFIX . "user` SET salt = '', password = '" . $this->db->escape(codecart_password_hash(codecart_password_input($password))) . "', code = '' WHERE user_id = '" . (int)$user_id . "'");
	}

	// Keep the existing VARCHAR(40) compatible with legacy stores. A 160-bit
	// digest of the random, expiring token fits without adding runtime DDL.
	private function resetCodeDigest(string $code): string {
		return substr(hash('sha256', $code), 0, 40);
	}

	public function editCode($email, $code) {
		$digest = is_string($code) && codecart_reset_code_valid($code) ? $this->resetCodeDigest($code) : '';
		$this->db->query("UPDATE `" . DB_PREFIX . "user` SET code = '" . $this->db->escape($digest) . "' WHERE LCASE(email) = '" . $this->db->escape(utf8_strtolower($email)) . "' AND status = '1'");
	}

	public function resetPasswordByCode($user_id, $code, $password): bool {
		if (!is_string($code) || !codecart_reset_code_valid($code)) { return false; }
		codecart_ensure_password_column($this->db, 'user');
		$hash = codecart_password_hash(codecart_password_input($password));
		// One conditional write consumes the token. Concurrent requests cannot reuse it.
		$this->db->query("UPDATE `" . DB_PREFIX . "user` SET salt = '', password = '" . $this->db->escape($hash) . "', code = '' WHERE user_id = '" . (int)$user_id . "' AND status = '1' AND code = '" . $this->db->escape($this->resetCodeDigest($code)) . "'");
		return $this->db->countAffected() === 1;
	}

	public function deleteUser($user_id) {
		return (new \CodeCart\Core\AdminRolePolicy($this->registry))->mutate(function ($policy) use ($user_id) {
			if (!$policy->canDeleteUser((int)$user_id)) { throw new \RuntimeException('Administrator role operation denied.'); }
			$this->db->query("DELETE FROM `" . DB_PREFIX . "user` WHERE user_id = '" . (int)$user_id . "'");
		});
	}

	public function canSaveUser($user_id, array $data): bool {
		return (new \CodeCart\Core\AdminRolePolicy($this->registry))->canSaveUser((int)$user_id, $data);
	}

	public function canDeleteUser($user_id): bool {
		return (new \CodeCart\Core\AdminRolePolicy($this->registry))->canDeleteUser((int)$user_id);
	}

	public function getUser($user_id) {
		$query = $this->db->query("SELECT *, (SELECT ug.name FROM `" . DB_PREFIX . "user_group` ug WHERE ug.user_group_id = u.user_group_id) AS user_group FROM `" . DB_PREFIX . "user` u WHERE u.user_id = '" . (int)$user_id . "'");

		return $query->row;
	}

	public function getUserByUsername($username) {
		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "user` WHERE username = '" . $this->db->escape($username) . "'");

		return $query->row;
	}

	public function getUserByEmail($email) {
		$query = $this->db->query("SELECT DISTINCT * FROM `" . DB_PREFIX . "user` WHERE LCASE(email) = '" . $this->db->escape(utf8_strtolower($email)) . "'");

		return $query->row;
	}

	public function getUserByCode($code) {
		if (!is_string($code) || !codecart_reset_code_valid($code)) {
			return array();
		}

		$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "user` WHERE code = '" . $this->db->escape($this->resetCodeDigest($code)) . "' AND status = '1'");

		return $query->row;
	}

	public function getUsers($data = array()) {
		$sql = "SELECT * FROM `" . DB_PREFIX . "user`";

		$sort_data = array(
			'username',
			'status',
			'date_added'
		);

		if (isset($data['sort']) && in_array($data['sort'], $sort_data)) {
			$sql .= " ORDER BY " . $data['sort'];
		} else {
			$sql .= " ORDER BY username";
		}

		if (isset($data['order']) && ($data['order'] == 'DESC')) {
			$sql .= " DESC";
		} else {
			$sql .= " ASC";
		}

		if (isset($data['start']) || isset($data['limit'])) {
			if ($data['start'] < 0) {
				$data['start'] = 0;
			}

			if ($data['limit'] < 1) {
				$data['limit'] = 20;
			}

			$sql .= " LIMIT " . (int)$data['start'] . "," . (int)$data['limit'];
		}

		$query = $this->db->query($sql);

		return $query->rows;
	}

	public function getTotalUsers() {
		$query = $this->db->query("SELECT COUNT(*) AS total FROM `" . DB_PREFIX . "user`");

		return $query->row['total'];
	}

	public function getTotalUsersByGroupId($user_group_id) {
		$query = $this->db->query("SELECT COUNT(*) AS total FROM `" . DB_PREFIX . "user` WHERE user_group_id = '" . (int)$user_group_id . "'");

		return $query->row['total'];
	}

	public function getTotalUsersByEmail($email) {
		$query = $this->db->query("SELECT COUNT(*) AS total FROM `" . DB_PREFIX . "user` WHERE LCASE(email) = '" . $this->db->escape(utf8_strtolower($email)) . "'");

		return $query->row['total'];
	}

	public function addLoginAttempt($username) {
		(new \CodeCart\Core\LoginProtection($this->registry))->recordFailure((string)$username);
	}

	public function getLoginAttempts($username) {
		$protection = new \CodeCart\Core\LoginProtection($this->registry);
		$total = $protection->attemptsForCurrentSource((string)$username);
		return $total > 0 ? array('total' => $total, 'date_modified' => date('Y-m-d H:i:s')) : array();
	}

	public function deleteLoginAttempts($username) {
		(new \CodeCart\Core\LoginProtection($this->registry))->recordSuccess((string)$username);
	}
}