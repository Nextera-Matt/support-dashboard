<?php

declare(strict_types=1);

namespace NexteraMatt\SupportDashboard\Auth;

use PDO;

/** The seeded demo users. There are no passwords because there is no authentication. */
final readonly class UserDirectory
{
    public function __construct(private PDO $db)
    {
    }

    /** @return list<User> */
    public function all(): array
    {
        $stmt = $this->db->prepare('SELECT id, name, role, team FROM users ORDER BY sort_order');
        $stmt->execute();

        $users = [];
        while (is_array($row = $stmt->fetch(PDO::FETCH_ASSOC))) {
            $users[] = User::fromArray($row);
        }

        return $users;
    }

    public function find(string $id): ?User
    {
        foreach ($this->all() as $user) {
            if ($user->id === $id) {
                return $user;
            }
        }

        return null;
    }
}
