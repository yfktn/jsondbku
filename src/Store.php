<?php
namespace Yfktn\Jsondbku;

use PDO;

class Store
{
    private $pdo;
    private $table;
    private $indexes = [];

    public function __construct($table, $dbFile)
    {
        $this->table = $table;
        $this->pdo = new PDO("sqlite:" . $dbFile);
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->exec(
            "CREATE TABLE IF NOT EXISTS {$this->table} (id INTEGER PRIMARY KEY AUTOINCREMENT, data TEXT)",
        );
    }

    public static function store($table, $dbFile)
    {
        return new self($table, $dbFile);
    }

    public function createIndex($field)
    {
        $indexName = "{$this->table}_idx_" . $field;
        if (!in_array($field, $this->indexes)) {
            $this->pdo->exec(
                "CREATE INDEX IF NOT EXISTS {$indexName} ON {$this->table} ((json_extract(data, '$.$field')))",
            );
            $this->indexes[] = $field;
        }
        return $this;
    }

    public function insert(array $record)
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO {$this->table} (data) VALUES (:data)",
        );
        $stmt->execute([":data" => json_encode($record)]);
        return $this->pdo->lastInsertId();
    }

    public function insertMany(array $records)
    {
        $i = 0;
        foreach ($records as $record) {
            $this->insert($record);
            $i++;
        }
        return $i;
    }

    public function where($fieldOrCallback, $operator = null, $value = null)
    {
        $qb = new QueryBuilder($this->pdo, $this->table);
        return $qb->where($fieldOrCallback, $operator, $value);
    }

    public function all()
    {
        $stmt = $this->pdo->query(
            "SELECT json(data) as data FROM {$this->table}",
        );
        return array_map(
            fn($row) => json_decode($row["data"], true),
            $stmt->fetchAll(PDO::FETCH_ASSOC),
        );
    }
}
