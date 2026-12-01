<?php
require_once "config.php";

$method = $_SERVER["REQUEST_METHOD"];
$input = getJsonInput();
if (empty($input)) {
    $input = $_POST;
}

$action = $_GET["action"] ?? $input["action"] ?? "dashboard";

function getRequestId($input)
{
    return $_GET["id"] ?? $input["id"] ?? null;
}

function validateRole($role)
{
    $allowedRoles = ["user", "admin"];
    if (!in_array($role, $allowedRoles, true)) {
        sendResponse(false, "Role must be user or admin.", null, 400);
    }
}

function validateAppointmentStatus($status)
{
    $allowedStatuses = ["upcoming", "completed", "cancelled"];
    if (!in_array($status, $allowedStatuses, true)) {
        sendResponse(false, "Status must be upcoming, completed, or cancelled.", null, 400);
    }
}

try {
    if ($method === "GET") {
        if ($action === "dashboard") {
            $usersCount = (int) $conn->query("SELECT COUNT(*) FROM users")->fetchColumn();
            $appointmentsCount = (int) $conn->query("SELECT COUNT(*) FROM appointments")->fetchColumn();
            $upcomingCount = (int) $conn->query("SELECT COUNT(*) FROM appointments WHERE status = 'upcoming'")->fetchColumn();
            $completedCount = (int) $conn->query("SELECT COUNT(*) FROM appointments WHERE status = 'completed'")->fetchColumn();
            $cancelledCount = (int) $conn->query("SELECT COUNT(*) FROM appointments WHERE status = 'cancelled'")->fetchColumn();

            sendResponse(true, "Dashboard data loaded.", [
                "users" => $usersCount,
                "appointments" => $appointmentsCount,
                "upcoming" => $upcomingCount,
                "completed" => $completedCount,
                "cancelled" => $cancelledCount
            ]);
        }

        if ($action === "users") {
            $id = $_GET["id"] ?? null;

            if ($id) {
                $stmt = $conn->prepare("
                    SELECT id, first_name, last_name, full_name, email, phone, role, created_at
                    FROM users
                    WHERE id = :id
                    LIMIT 1
                ");
                $stmt->bindParam(":id", $id, PDO::PARAM_INT);
                $stmt->execute();
                $user = $stmt->fetch();

                if (!$user) {
                    sendResponse(false, "User not found.", null, 404);
                }

                sendResponse(true, "User loaded.", $user);
            }

            $stmt = $conn->prepare("
                SELECT id, first_name, last_name, full_name, email, phone, role, created_at
                FROM users
                ORDER BY created_at DESC
            ");
            $stmt->execute();
            sendResponse(true, "Users loaded.", $stmt->fetchAll());
        }

        if ($action === "appointments") {
            $id = $_GET["id"] ?? null;

            $baseSql = "
                SELECT a.*, u.full_name AS user_full_name, u.email AS user_email
                FROM appointments a
                LEFT JOIN users u ON a.user_id = u.id
            ";

            if ($id) {
                $stmt = $conn->prepare($baseSql . " WHERE a.id = :id LIMIT 1");
                $stmt->bindParam(":id", $id, PDO::PARAM_INT);
                $stmt->execute();
                $appointment = $stmt->fetch();

                if (!$appointment) {
                    sendResponse(false, "Appointment not found.", null, 404);
                }

                sendResponse(true, "Appointment loaded.", $appointment);
            }

            $stmt = $conn->prepare($baseSql . " ORDER BY a.service_date DESC, a.service_time DESC");
            $stmt->execute();
            sendResponse(true, "Appointments loaded.", $stmt->fetchAll());
        }

        sendResponse(false, "Unknown admin action.", null, 400);
    }

    if ($method === "POST") {
        if ($action === "create_user") {
            $firstName = trim($input["first_name"] ?? $input["firstName"] ?? "");
            $lastName = trim($input["last_name"] ?? $input["lastName"] ?? "");
            $email = trim($input["email"] ?? "");
            $phone = trim($input["phone"] ?? "");
            $password = $input["password"] ?? "";
            $role = trim($input["role"] ?? "user");

            if ($firstName === "" || $lastName === "" || $email === "" || $phone === "" || $password === "") {
                sendResponse(false, "All required user fields must be filled.", null, 400);
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                sendResponse(false, "Enter a valid email address.", null, 400);
            }
            if (!preg_match("/^0\d{9}$/", $phone)) {
                sendResponse(false, "Phone number must start with 0 and be exactly 10 digits.", null, 400);
            }
            if (strlen($password) < 6) {
                sendResponse(false, "Password must be at least 6 characters.", null, 400);
            }
            validateRole($role);

            $checkStmt = $conn->prepare("SELECT id FROM users WHERE email = :email LIMIT 1");
            $checkStmt->bindParam(":email", $email);
            $checkStmt->execute();
            if ($checkStmt->fetch()) {
                sendResponse(false, "Email address already exists.", null, 409);
            }

            $fullName = $firstName . " " . $lastName;
            $passwordHash = password_hash($password, PASSWORD_DEFAULT);

            $stmt = $conn->prepare("
                INSERT INTO users (first_name, last_name, full_name, email, phone, password, role, created_at)
                VALUES (:first_name, :last_name, :full_name, :email, :phone, :password, :role, NOW())
            ");
            $stmt->execute([
                "first_name" => $firstName,
                "last_name" => $lastName,
                "full_name" => $fullName,
                "email" => $email,
                "phone" => $phone,
                "password" => $passwordHash,
                "role" => $role
            ]);

            sendResponse(true, "User created successfully.", [
                "id" => $conn->lastInsertId()
            ], 201);
        }

        sendResponse(false, "Unknown admin POST action.", null, 400);
    }

    if ($method === "PUT") {
        if ($action === "update_user") {
            $id = getRequestId($input);
            if (!$id) {
                sendResponse(false, "User ID is required.", null, 400);
            }

            $firstName = trim($input["first_name"] ?? $input["firstName"] ?? "");
            $lastName = trim($input["last_name"] ?? $input["lastName"] ?? "");
            $email = trim($input["email"] ?? "");
            $phone = trim($input["phone"] ?? "");
            $role = trim($input["role"] ?? "user");
            $password = $input["password"] ?? "";

            if ($firstName === "" || $lastName === "" || $email === "" || $phone === "") {
                sendResponse(false, "All required user fields must be filled.", null, 400);
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                sendResponse(false, "Enter a valid email address.", null, 400);
            }
            if (!preg_match("/^0\d{9}$/", $phone)) {
                sendResponse(false, "Phone number must start with 0 and be exactly 10 digits.", null, 400);
            }
            validateRole($role);

            $duplicateStmt = $conn->prepare("SELECT id FROM users WHERE email = :email AND id != :id LIMIT 1");
            $duplicateStmt->execute([
                "email" => $email,
                "id" => $id
            ]);
            if ($duplicateStmt->fetch()) {
                sendResponse(false, "Email address already belongs to another user.", null, 409);
            }

            $fullName = $firstName . " " . $lastName;

            if ($password !== "") {
                if (strlen($password) < 6) {
                    sendResponse(false, "Password must be at least 6 characters.", null, 400);
                }

                $passwordHash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $conn->prepare("
                    UPDATE users SET
                        first_name = :first_name,
                        last_name = :last_name,
                        full_name = :full_name,
                        email = :email,
                        phone = :phone,
                        password = :password,
                        role = :role
                    WHERE id = :id
                ");
                $stmt->execute([
                    "first_name" => $firstName,
                    "last_name" => $lastName,
                    "full_name" => $fullName,
                    "email" => $email,
                    "phone" => $phone,
                    "password" => $passwordHash,
                    "role" => $role,
                    "id" => $id
                ]);
            } else {
                $stmt = $conn->prepare("
                    UPDATE users SET
                        first_name = :first_name,
                        last_name = :last_name,
                        full_name = :full_name,
                        email = :email,
                        phone = :phone,
                        role = :role
                    WHERE id = :id
                ");
                $stmt->execute([
                    "first_name" => $firstName,
                    "last_name" => $lastName,
                    "full_name" => $fullName,
                    "email" => $email,
                    "phone" => $phone,
                    "role" => $role,
                    "id" => $id
                ]);
            }

            if ($stmt->rowCount() === 0) {
                sendResponse(false, "User not found or no changes made.", null, 404);
            }

            sendResponse(true, "User updated successfully.");
        }

        if ($action === "update_appointment_status") {
            $id = getRequestId($input);
            $status = trim($input["status"] ?? "");

            if (!$id || $status === "") {
                sendResponse(false, "Appointment ID and status are required.", null, 400);
            }

            validateAppointmentStatus($status);

            $stmt = $conn->prepare("
                UPDATE appointments
                SET status = :status, updated_at = NOW()
                WHERE id = :id
            ");
            $stmt->execute([
                "status" => $status,
                "id" => $id
            ]);

            if ($stmt->rowCount() === 0) {
                sendResponse(false, "Appointment not found or no changes made.", null, 404);
            }

            sendResponse(true, "Appointment status updated successfully.");
        }

        sendResponse(false, "Unknown admin PUT action.", null, 400);
    }

    if ($method === "DELETE") {
        if ($action === "delete_user") {
            $id = getRequestId($input);
            if (!$id) {
                sendResponse(false, "User ID is required.", null, 400);
            }

            $conn->beginTransaction();

            $appointmentStmt = $conn->prepare("DELETE FROM appointments WHERE user_id = :id");
            $appointmentStmt->bindParam(":id", $id, PDO::PARAM_INT);
            $appointmentStmt->execute();

            $userStmt = $conn->prepare("DELETE FROM users WHERE id = :id");
            $userStmt->bindParam(":id", $id, PDO::PARAM_INT);
            $userStmt->execute();

            if ($userStmt->rowCount() === 0) {
                $conn->rollBack();
                sendResponse(false, "User not found.", null, 404);
            }

            $conn->commit();
            sendResponse(true, "User and related appointments deleted successfully.");
        }

        if ($action === "delete_appointment") {
            $id = getRequestId($input);
            if (!$id) {
                sendResponse(false, "Appointment ID is required.", null, 400);
            }

            $stmt = $conn->prepare("DELETE FROM appointments WHERE id = :id");
            $stmt->bindParam(":id", $id, PDO::PARAM_INT);
            $stmt->execute();

            if ($stmt->rowCount() === 0) {
                sendResponse(false, "Appointment not found.", null, 404);
            }

            sendResponse(true, "Appointment deleted successfully.");
        }

        sendResponse(false, "Unknown admin DELETE action.", null, 400);
    }

    sendResponse(false, "Request method is not allowed.", null, 405);
} catch (PDOException $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    sendResponse(false, "Admin operation failed.", null, 500);
}
?>
