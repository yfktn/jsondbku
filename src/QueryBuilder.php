<?php
namespace Yfktn\Jsondbku;

use PDO;
use Closure;

class QueryBuilder
{
    protected $pdo;
    protected $collection;
    protected $conditions = [];
    protected $orderBy = [];
    protected $limit = null;
    protected $offset = 0;
    protected $selectedFields = ["*"];
    protected $groupBy = null;

    public function __construct($pdo, $collection)
    {
        $this->pdo = $pdo;
        $this->collection = $collection;
    }

    // ========== WHERE SYSTEM ==========
    public function where($field, $operator = null, $value = null)
    {
        if ($field instanceof Closure) {
            $nested = new static($this->pdo, $this->collection);
            $field($nested);
            $this->conditions[] = [
                "nested" => $nested->conditions,
                "boolean" => "AND",
            ];
        } else {
            $this->conditions[] = [
                "field" => $field,
                "operator" => $operator,
                "value" => $value,
                "boolean" => "AND",
            ];
        }
        return $this;
    }

    public function orWhere($field, $operator = null, $value = null)
    {
        if ($field instanceof Closure) {
            $nested = new static($this->pdo, $this->collection);
            $field($nested);
            $this->conditions[] = [
                "nested" => $nested->conditions,
                "boolean" => "OR",
            ];
        } else {
            $this->conditions[] = [
                "field" => $field,
                "operator" => $operator,
                "value" => $value,
                "boolean" => "OR",
            ];
        }
        return $this;
    }

    public function whereBetween($field, array $range)
    {
        $this->conditions[] = [
            "type" => "between",
            "field" => $field,
            "range" => $range,
            "boolean" => "AND",
        ];
        return $this;
    }

    public function whereIn($field, array $values)
    {
        $this->conditions[] = [
            "type" => "in",
            "field" => $field,
            "values" => $values,
            "boolean" => "AND",
        ];
        return $this;
    }

    protected function detectParamType($value)
    {
        if (is_int($value)) {
            return PDO::PARAM_INT;
        }
        if (is_bool($value)) {
            return PDO::PARAM_BOOL;
        }
        if (is_null($value)) {
            return PDO::PARAM_NULL;
        }
        return PDO::PARAM_STR;
    }

    // ========== SELECT ==========
    public function select(...$fields)
    {
        $this->selectedFields = $fields ?: ["*"];
        return $this;
    }

    // ========== ORDER / LIMIT ==========
    public function orderBy($field, $direction = "asc")
    {
        $dir = strtolower($direction) === "desc" ? "DESC" : "ASC";
        $this->orderBy[] = ["field" => $field, "direction" => $dir];
        return $this;
    }

    public function limit($count, $offset = 0)
    {
        $this->limit = (int) $count;
        $this->offset = (int) $offset;
        return $this;
    }

    // ========== GROUP BY ==========
    public function groupBy($field)
    {
        $this->groupBy = $field;
        return $this;
    }

    // ========== BUILD SQL ==========
    protected function buildConditions(&$bindings)
    {
        $parts = [];
        foreach ($this->conditions as $cond) {
            if (isset($cond["nested"])) {
                $nestedBindings = [];
                $nestedSql = new static($this->pdo, $this->collection)
                    ->setConditions($cond["nested"])
                    ->buildConditions($nestedBindings);
                $bindings = array_merge($bindings, $nestedBindings);
                $parts[] = "(" . $nestedSql . ")";
            } elseif (isset($cond["type"]) && $cond["type"] === "between") {
                $parts[] =
                    "json_extract(data, '$." .
                    $cond["field"] .
                    "') BETWEEN ? AND ?";
                $bindings[] = $cond["range"][0];
                $bindings[] = $cond["range"][1];
            } elseif (isset($cond["type"]) && $cond["type"] === "in") {
                $placeholders = implode(
                    ",",
                    array_fill(0, count($cond["values"]), "?"),
                );
                $parts[] =
                    "json_extract(data, '$." .
                    $cond["field"] .
                    "') IN ($placeholders)";
                foreach ($cond["values"] as $v) {
                    $bindings[] = $v;
                }
            } else {
                $parts[] =
                    "json_extract(data, '$." .
                    $cond["field"] .
                    "') " .
                    $cond["operator"] .
                    " ?";
                $bindings[] = $cond["value"];
            }

            $last = array_pop($parts);
            $boolean = $cond["boolean"] ?? "AND";
            if (!empty($parts)) {
                $parts[] = $boolean . " " . $last;
            } else {
                $parts[] = $last;
            }
        }
        return implode(" ", $parts);
    }

    protected function setConditions(array $conds)
    {
        $this->conditions = $conds;
        return $this;
    }

    protected function buildQuery(&$bindings)
    {
        $fieldsSql = $this->selectedFields === ["*"]
            ? "data"
            : implode(
                ", ",
                array_map(
                    fn($f) => "json_extract(data, '$.$f') AS $f",
                    $this->selectedFields,
                ),
            );

        $sql = "SELECT $fieldsSql FROM collections WHERE collection = ?";
        $bindings[] = $this->collection;

        if ($this->conditions) {
            $sql .= " AND " . $this->buildConditions($bindings);
        }

        if ($this->groupBy) {
            $sql .= " GROUP BY json_extract(data, '$." . $this->groupBy . "')";
        }

        if (!empty($this->orderBy)) {
            $orderParts = [];
            foreach ($this->orderBy as $o) {
                $orderParts[] =
                    "json_extract(data, '$." .
                    $o["field"] .
                    "') " .
                    $o["direction"];
            }
            $sql .= " ORDER BY " . implode(", ", $orderParts);
        }

        if ($this->limit !== null) {
            $sql .= " LIMIT " . $this->limit . " OFFSET " . $this->offset;
        }

        return $sql;
    }

    // ========== EXECUTION ==========
    public function fetch()
    {
        $bindings = [];
        $sql = $this->buildQuery($bindings);
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($bindings);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function first()
    {
        $this->limit(1);
        $data = $this->fetch();
        return $data ? $data[0] : null;
    }

    // ========== AGGREGATE ==========
    public function count()
    {
        return $this->aggregate("COUNT", "*");
    }

    public function sum($field)
    {
        return $this->aggregate("SUM", $field);
    }

    public function avg($field)
    {
        return $this->aggregate("AVG", $field);
    }

    public function max($field)
    {
        return $this->aggregate("MAX", $field);
    }

    public function min($field)
    {
        return $this->aggregate("MIN", $field);
    }

    protected function aggregate($func, $field)
    {
        $bindings = [];
        $sql =
            "SELECT {$func}(" .
            ($field === "*" ? "*" : "json_extract(data, '$.$field')") .
            ") AS value FROM collections WHERE collection = ?";
        $bindings[] = $this->collection;

        if ($this->conditions) {
            $sql .= " AND " . $this->buildConditions($bindings);
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($bindings);
        return $stmt->fetchColumn();
    }
}
