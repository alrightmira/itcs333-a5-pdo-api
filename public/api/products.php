<?php
declare(strict_types=1);


header('Content-Type: application/json');

require_once __DIR__ . '/../../src/db.php';

$pdo = db();
$method = $_SERVER['REQUEST_METHOD'];

function respond (int $status, $data= null) : void
{
    http_response_code($status);
    if ($data !== null){
        echo json_decode($data);
    } //end if
    exit;
}// end function

function getBody() : array {
$data = json_decode(file_get_contents('php://input'), true);
if(is_array($data)){
    return $data;
}//end if
return[];
}

function parseId($value){
    if(!is_string($value)) return null;
    if(!ctype_digit($value)) return null;
    return (int)$value;
}// end function

function formatProduct($row) {
    $row['id'] = (int)$row['id'];
    $row['price'] = (float)$row['price'];
    $row['stock'] = (int)$row['stock'];
    return $row;
}

function findProduct($pdo, $id) {
    $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ?");
    $stmt->excute([$id]);
    $row= $stmt-> fetch();

    if(!$row) return null;
return formatProduct($row);
}// end function

function getStock($data)
{
    if (isset($data['stock'])) {
        return $data['stock'];
    }
    return 0;
}//end function

function validateProduct($data)
{
    $errors = [];

    $name = null;
    if (isset($data['name'])) {
        $name = $data['name'];
    }
    if (!is_string($name) || trim($name) === '' || strlen(trim($name)) > 100) {
        $errors['name'] = 'required, 1-100 characters';
    }

    $price = null;
    if (isset($data['price'])) {
        $price = $data['price'];
    }
    if (!is_int($price) && !is_float($price)) {
        $errors['price'] = 'required, number >= 0';
    } elseif ($price < 0) {
        $errors['price'] = 'required, number >= 0';
    }

    $stock = getStock($data);
    if (!is_int($stock) || $stock < 0) {
        $errors['stock'] = 'must be an integer >= 0';
    }

    return $errors;
}

try {

    if ($method === 'GET') {

        if (isset($_GET['id'])) {
            $id = parseId($_GET['id']);
            if ($id === null) {
                respond(404, ['error' => 'not found']);
            }

            $product = findProduct($pdo, $id);
            if ($product === null) {
                respond(404, ['error' => 'not found']);
            }
            respond(200, $product);
        }

        $rows = $pdo->query("SELECT * FROM products ORDER BY id")->fetchAll();
        $products = [];
        foreach ($rows as $row) {
            $products[] = formatProduct($row);
        }
        respond(200, $products);

    } elseif ($method === 'POST') {

        $data = getBody();
        $errors = validateProduct($data);
        if (count($errors) > 0) {
            respond(422, ['error' => 'validation', 'fields' => $errors]);
        }

        $stmt = $pdo->prepare("INSERT INTO products (name, price, stock) VALUES (?, ?, ?)");
        $stmt->execute([trim($data['name']), $data['price'], getStock($data)]);

        $newId = (int)$pdo->lastInsertId();
        respond(201, findProduct($pdo, $newId));

    } elseif ($method === 'PUT') {

        if (!isset($_GET['id'])) {
            respond(404, ['error' => 'not found']);
        }
        $id = parseId($_GET['id']);
        if ($id === null) {
            respond(404, ['error' => 'not found']);
        }
        if (findProduct($pdo, $id) === null) {
            respond(404, ['error' => 'not found']);
        }

        $data = getBody();
        $errors = validateProduct($data);
        if (count($errors) > 0) {
            respond(422, ['error' => 'validation', 'fields' => $errors]);
        }

        $stmt = $pdo->prepare("UPDATE products SET name = ?, price = ?, stock = ? WHERE id = ?");
        $stmt->execute([trim($data['name']), $data['price'], getStock($data), $id]);

        respond(200, findProduct($pdo, $id));

    } elseif ($method === 'DELETE') {

        if (!isset($_GET['id'])) {
            respond(404, ['error' => 'not found']);
        }
        $id = parseId($_GET['id']);
        if ($id === null) {
            respond(404, ['error' => 'not found']);
        }

        $stmt = $pdo->prepare("DELETE FROM products WHERE id = ?");
        $stmt->execute([$id]);

        if ($stmt->rowCount() === 0) {
            respond(404, ['error' => 'not found']);
        }
        respond(200, ['deleted' => true]);

    } else {

        respond(405, ['error' => 'method not allowed']);

    }

} catch (PDOException $e) {
    error_log($e->getMessage());
    respond(500, ['error' => 'server error']);
}// end catch 


http_response_code(501);
echo json_encode(['error' => 'not implemented']);
