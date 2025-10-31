<?php

use Yfktn\Jsondbku\Store;

class UtilTestJsondbku
{
    public static function getDbPath($fileDb)
    {
        return __DIR__ .
            DIRECTORY_SEPARATOR .
            "db" .
            DIRECTORY_SEPARATOR .
            $fileDb;
    }
}

test("Bisa membuat data store", function () {
    $dbPath = UtilTestJsondbku::getDbPath("test.db");
    $user = Store::store("user", $dbPath);
    expect(file_exists($dbPath))->toBeTrue();
});

test("Bisa melakukan insert data", function () {
    $dbPath = UtilTestJsondbku::getDbPath("test.db");
    $users = Store::store("user", $dbPath);

    $users->insert(["name" => "Yan", "age" => 28, "city" => "Palangka Raya"]);
    $users->insert(["name" => "Dewi", "age" => 35, "city" => "Jakarta"]);
    $users->insert(["name" => "Rina", "age" => 25, "city" => "Palangka Raya"]);

    $result = $users->all();
    expect(count($result))->toBe(3);
    expect($result)->toBeArray();
});
