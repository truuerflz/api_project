<?php

include_once 'config/Database.php';
include_once 'config/Auth.php';

// Заголовки для JSON
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE");
header("Access-Control-Max-Age: 3600");
header("Access-Control-Allow-Headers: Content-Type, Access-Control-Allow-Headers, Authorization, X-Requested-With, X-API-Key");

// Создание подключения к БД
$database = new Database();
$db = $database->getConnection();

$auth = new Auth($db);

$method = $_SERVER['REQUEST_METHOD'];

$headers = getallheaders();
$api_key = isset($headers['X-API-Key']) ? $headers['X-API-Key'] : '';

// Проверка аутентификации для всех методов, кроме OPTIONS
if ($method != 'OPTIONS') {
    if (!$auth->validateApiKey($api_key)) {
        http_response_code(401);
        echo json_encode(array("message" => "Доступ запрещен. Неверный или отсутствующий API-ключ."));
        exit();
    }
}

$request_uri = $_SERVER['REQUEST_URI'];
$path = parse_url($request_uri, PHP_URL_PATH);

$base_path = '/api_project'; 
$path = str_replace($base_path, '', $path);

$path_parts = explode('/', trim($path, '/'));

$entity = '';
$id = null;

if (count($path_parts) === 1 && $path_parts[0] === 'projects') {
    // Случай: /api_project/projects
    $entity = 'projects';
} elseif (count($path_parts) === 2 && $path_parts[0] === 'projects' && is_numeric($path_parts[1])) {
    // Случай: /api_project/projects/123
    $entity = 'projects';
    $id = $path_parts[1];
} elseif (count($path_parts) === 1 && is_numeric($path_parts[0])) {
    // Случай: /api_project/123 (альтернативный формат)
    $entity = 'projects';
    $id = $path_parts[0];
} elseif (count($path_parts) === 0 || (count($path_parts) === 1 && $path_parts[0] === '')) {
    // Случай: /api_project/ - корневой путь
    $entity = 'projects';
} else {
    // Неизвестный путь
    http_response_code(404);
    echo json_encode(array("message" => "Сущность не найдена. Используйте: /projects или /projects/{id}"));
    exit();
}

switch ($method) {
    case 'GET':
        if ($id) {
            getProject($db, $id);
        } else {
            getProjects($db);
        }
        break;
    case 'POST':
        createProject($db);
        break;
    case 'PUT':
        if ($id) {
            updateProject($db, $id);
        } else {
            http_response_code(400);
            echo json_encode(array("message" => "Не указан ID проекта."));
        }
        break;
    case 'DELETE':
        if ($id) {
            deleteProject($db, $id);
        } else {
            http_response_code(400);
            echo json_encode(array("message" => "Не указан ID проекта."));
        }
        break;
    case 'OPTIONS':
        http_response_code(200);
        break;
    default:
        http_response_code(405);
        echo json_encode(array("message" => "Метод не поддерживается."));
        break;
}

// Функция для получения всех проектов
function getProjects($db) {
    $query = "SELECT id, name, description, start_date, end_date FROM projects";
    $stmt = $db->prepare($query);
    $stmt->execute();
    
    $projects = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    http_response_code(200);
    echo json_encode($projects);
}

// Функция для получения одного проекта по ID
function getProject($db, $id) {
    $query = "SELECT id, name, description, start_date, end_date FROM projects WHERE id = ?";
    $stmt = $db->prepare($query);
    $stmt->execute([$id]);
    
    if ($stmt->rowCount() > 0) {
        $project = $stmt->fetch(PDO::FETCH_ASSOC);
        http_response_code(200);
        echo json_encode($project);
    } else {
        http_response_code(404);
        echo json_encode(array("message" => "Проект не найден."));
    }
}

// Функция для создания проекта
function createProject($db) {
    $data = json_decode(file_get_contents("php://input"), true);
    
    if (!isset($data['name']) || empty($data['name'])) {
        http_response_code(400);
        echo json_encode(array("message" => "Необходимо указать название проекта."));
        return;
    }
    
    if (!isset($data['start_date']) || empty($data['start_date'])) {
        http_response_code(400);
        echo json_encode(array("message" => "Необходимо указать дату начала проекта."));
        return;
    }
    
    $query = "INSERT INTO projects (name, description, start_date, end_date) 
              VALUES (:name, :description, :start_date, :end_date)";
    
    $stmt = $db->prepare($query);
    
    $stmt->bindParam(":name", $data['name']);
    $stmt->bindParam(":description", $data['description']);
    $stmt->bindParam(":start_date", $data['start_date']);
    $stmt->bindParam(":end_date", $data['end_date']);
    
    if ($stmt->execute()) {
        http_response_code(201);
        echo json_encode(array(
            "message" => "Проект создан.",
            "id" => $db->lastInsertId()
        ));
    } else {
        http_response_code(503);
        echo json_encode(array("message" => "Невозможно создать проект."));
    }
}

// Функция для обновления проекта
function updateProject($db, $id) {
    $checkQuery = "SELECT id FROM projects WHERE id = ?";
    $checkStmt = $db->prepare($checkQuery);
    $checkStmt->execute([$id]);
    
    if ($checkStmt->rowCount() == 0) {
        http_response_code(404);
        echo json_encode(array("message" => "Проект не найден."));
        return;
    }
    
    $data = json_decode(file_get_contents("php://input"), true);
    
    $fields = [];
    $params = [];
    
    if (isset($data['name'])) {
        $fields[] = "name = ?";
        $params[] = $data['name'];
    }
    if (isset($data['description'])) {
        $fields[] = "description = ?";
        $params[] = $data['description'];
    }
    if (isset($data['start_date'])) {
        $fields[] = "start_date = ?";
        $params[] = $data['start_date'];
    }
    if (isset($data['end_date'])) {
        $fields[] = "end_date = ?";
        $params[] = $data['end_date'];
    }
    
    if (empty($fields)) {
        http_response_code(400);
        echo json_encode(array("message" => "Нет данных для обновления."));
        return;
    }
    
    $params[] = $id; // для условия WHERE
    
    $query = "UPDATE projects SET " . implode(', ', $fields) . " WHERE id = ?";
    $stmt = $db->prepare($query);
    
    if ($stmt->execute($params)) {
        http_response_code(200);
        echo json_encode(array("message" => "Проект обновлен."));
    } else {
        http_response_code(503);
        echo json_encode(array("message" => "Невозможно обновить проект."));
    }
}

// Функция для удаления проекта
function deleteProject($db, $id) {
    $checkQuery = "SELECT id FROM projects WHERE id = ?";
    $checkStmt = $db->prepare($checkQuery);
    $checkStmt->execute([$id]);
    
    if ($checkStmt->rowCount() == 0) {
        http_response_code(404);
        echo json_encode(array("message" => "Проект не найден."));
        return;
    }
    
    $query = "DELETE FROM projects WHERE id = ?";
    $stmt = $db->prepare($query);
    
    if ($stmt->execute([$id])) {
        http_response_code(200);
        echo json_encode(array("message" => "Проект удален."));
    } else {
        http_response_code(503);
        echo json_encode(array("message" => "Невозможно удалить проект."));
    }
}
?>