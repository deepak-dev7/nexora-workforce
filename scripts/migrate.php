<?php
declare(strict_types=1);

use Nexora\Policies\Access;

$db = require dirname(__DIR__) . '/bootstrap/app.php';
if ((int) $db->scalar("SELECT GET_LOCK(CONCAT('nexora:', SHA1(DATABASE())), 10)") !== 1) {
    throw new RuntimeException('Another migration is running.');
}
try {
    $db->pdo->exec('CREATE TABLE IF NOT EXISTS schema_migrations (name VARCHAR(190) PRIMARY KEY, applied_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB');
    foreach (glob(BASE_PATH . '/database/migrations/*.{sql,php}', GLOB_BRACE) as $file) {
        $name = basename($file);
        if ($db->scalar('SELECT 1 FROM schema_migrations WHERE name = ?', [$name])) {
            continue;
        }
        if (str_ends_with($file, '.sql')) {
            foreach (explode(';', file_get_contents($file)) as $statement) {
                if (trim($statement) !== '') {
                    $db->pdo->exec($statement);
                }
            }
        } else {
            foreach (require $file as [$table, $nameOfConstraint, $columns, $reference]) {
                if (!$db->scalar('SELECT 1 FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND CONSTRAINT_NAME=?', [$table,$nameOfConstraint])) {
                    $db->pdo->exec("ALTER TABLE $table ADD CONSTRAINT $nameOfConstraint FOREIGN KEY $columns REFERENCES $reference");
                }
            }
        }
        $db->insert('schema_migrations', ['name' => $name]);
        echo "Applied $name\n";
    }

    $db->transaction(function () use ($db) {
        foreach (Access::ROLES as $role => $label) {
            $db->query('INSERT IGNORE INTO roles (id,label) VALUES (?,?)', [$role, $label]);
            foreach (Access::grants($role) as $grant) {
                $db->query('INSERT IGNORE INTO permissions (id) VALUES (?)', [$grant]);
                $db->query('INSERT IGNORE INTO role_permissions (role_id,permission_id) VALUES (?,?)', [$role, $grant]);
            }
        }
    });
} finally {
    $db->scalar("SELECT RELEASE_LOCK(CONCAT('nexora:', SHA1(DATABASE())))");
}
echo "Schema and roles are ready.\n";
