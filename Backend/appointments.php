<?php
require_once "config.php";

$method = $_SERVER["REQUEST_METHOD"];

function normalizeAppointmentInput($data)
{
    return [
        "user_id" => trim($data["user_id"] ?? $data["userId"] ?? ""),
        "patient_name" => trim($data["patient_name"] ?? $data["patientName"] ?? ""),
        "patient_age" => trim($data["patient_age"] ?? $data["patientAge"] ?? ""),
        "patient_nic" => trim($data["patient_nic"] ?? $data["patientNic"] ?? ""),
        "patient_phone" => trim($data["patient_phone"] ?? $data["patientPhone"] ?? ""),
        "patient_address" => trim($data["patient_address"] ?? $data["patientAddress"] ?? ""),
        "medical_notes" => trim($data["medical_notes"] ?? $data["appointmentNotes"] ?? $data["notes"] ?? ""),
        "guardian_name" => trim($data["guardian_name"] ?? $data["guardianName"] ?? ""),
        "guardian_phone" => trim($data["guardian_phone"] ?? $data["guardianPhone"] ?? ""),
        "guardian_relation" => trim($data["guardian_relation"] ?? $data["guardianRelation"] ?? ""),
        "care_service" => trim($data["care_service"] ?? $data["careService"] ?? ""),
        "number_of_days" => trim($data["number_of_days"] ?? $data["numberOfDays"] ?? ""),
        "caregiver_gender" => trim($data["caregiver_gender"] ?? $data["caregiverGender"] ?? ""),
        "service_date" => trim($data["service_date"] ?? $data["appointmentDate"] ?? $data["date"] ?? ""),
        "service_time" => trim($data["service_time"] ?? $data["appointmentTime"] ?? $data["time"] ?? ""),
        "status" => trim($data["status"] ?? "upcoming")
    ];
}

function validateAppointmentInput($appointment, $isUpdate = false)
{
    $requiredFields = [
        "patient_name" => "Patient full name is required.",
        "patient_age" => "Patient age is required.",
        "patient_nic" => "Patient NIC / ID is required.",
        "patient_phone" => "Patient phone is required.",
        "patient_address" => "Patient address is required.",
        "medical_notes" => "Medical conditions / special notes are required.",
        "guardian_name" => "Guardian name is required.",
        "guardian_phone" => "Guardian phone is required.",
        "guardian_relation" => "Relationship to patient is required.",
        "care_service" => "Care service is required.",
        "number_of_days" => "Number of days is required.",
        "caregiver_gender" => "Caregiver gender preference is required.",
        "service_date" => "Service start date is required.",
        "service_time" => "Service time is required."
    ];

    if (!$isUpdate && $appointment["user_id"] === "") {
        sendResponse(false, "User ID is required.", null, 400);
    }

    foreach ($requiredFields as $field => $message) {
        if ($appointment[$field] === "") {
            sendResponse(false, $message, null, 400);
        }
    }

    $age = (int) $appointment["patient_age"];
    if ($age < 40 || $age > 150) {
        sendResponse(false, "Patient age must be between 40 and 150.", null, 400);
    }

    if (!preg_match("/^(\d{9}[VXvx]|\d{12})$/", $appointment["patient_nic"])) {
        sendResponse(false, "Patient NIC / ID must be 9 digits plus V/X or 12 digits.", null, 400);
    }

    if (!preg_match("/^0\d{9}$/", $appointment["patient_phone"])) {
        sendResponse(false, "Patient phone must start with 0 and be exactly 10 digits.", null, 400);
    }

    if (!preg_match("/^0\d{9}$/", $appointment["guardian_phone"])) {
        sendResponse(false, "Guardian phone must start with 0 and be exactly 10 digits.", null, 400);
    }

    $allowedStatuses = ["upcoming", "completed", "cancelled"];
    if (!in_array($appointment["status"], $allowedStatuses, true)) {
        sendResponse(false, "Status must be upcoming, completed, or cancelled.", null, 400);
    }

    $serviceDateTime = strtotime($appointment["service_date"] . " " . $appointment["service_time"]);
    if ($serviceDateTime === false) {
        sendResponse(false, "Service date or time is invalid.", null, 400);
    }
}

try {
    if ($method === "GET") {
        $id = $_GET["id"] ?? null;
        $userId = $_GET["user_id"] ?? $_GET["userId"] ?? null;

        if ($id) {
            $sql = "
                SELECT a.*, u.full_name AS user_full_name, u.email AS user_email
                FROM appointments a
                LEFT JOIN users u ON a.user_id = u.id
                WHERE a.id = :id
                LIMIT 1
            ";
            $stmt = $conn->prepare($sql);
            $stmt->bindParam(":id", $id, PDO::PARAM_INT);
            $stmt->execute();
            $appointment = $stmt->fetch();

            if (!$appointment) {
                sendResponse(false, "Appointment not found.", null, 404);
            }

            sendResponse(true, "Appointment loaded.", $appointment);
        }

        if ($userId) {
            $sql = "
                SELECT a.*, u.full_name AS user_full_name, u.email AS user_email
                FROM appointments a
                LEFT JOIN users u ON a.user_id = u.id
                WHERE a.user_id = :user_id
                ORDER BY a.service_date DESC, a.service_time DESC
            ";
            $stmt = $conn->prepare($sql);
            $stmt->bindParam(":user_id", $userId, PDO::PARAM_INT);
        } else {
            // Admin read-all operation.
            $sql = "
                SELECT a.*, u.full_name AS user_full_name, u.email AS user_email
                FROM appointments a
                LEFT JOIN users u ON a.user_id = u.id
                ORDER BY a.service_date DESC, a.service_time DESC
            ";
            $stmt = $conn->prepare($sql);
        }

        $stmt->execute();
        sendResponse(true, "Appointments loaded.", $stmt->fetchAll());
    }

    if ($method === "POST") {
        $data = getJsonInput();
        if (empty($data)) {
            $data = $_POST;
        }

        $appointment = normalizeAppointmentInput($data);
        validateAppointmentInput($appointment);

        $sql = "
            INSERT INTO appointments (
                user_id, patient_name, patient_age, patient_nic, patient_phone,
                patient_address, medical_notes, guardian_name, guardian_phone,
                guardian_relation, care_service, number_of_days, caregiver_gender,
                service_date, service_time, status, created_at, updated_at
            ) VALUES (
                :user_id, :patient_name, :patient_age, :patient_nic, :patient_phone,
                :patient_address, :medical_notes, :guardian_name, :guardian_phone,
                :guardian_relation, :care_service, :number_of_days, :caregiver_gender,
                :service_date, :service_time, :status, NOW(), NOW()
            )
        ";
        $stmt = $conn->prepare($sql);
        $stmt->execute($appointment);

        sendResponse(true, "Appointment created successfully.", [
            "id" => $conn->lastInsertId()
        ], 201);
    }

    if ($method === "PUT") {
        $data = getJsonInput();
        $id = $data["id"] ?? $_GET["id"] ?? null;

        if (!$id) {
            sendResponse(false, "Appointment ID is required.", null, 400);
        }

        $appointment = normalizeAppointmentInput($data);
        validateAppointmentInput($appointment, true);

        $existsStmt = $conn->prepare("SELECT id FROM appointments WHERE id = :id LIMIT 1");
        $existsStmt->bindParam(":id", $id, PDO::PARAM_INT);
        $existsStmt->execute();

        if (!$existsStmt->fetch()) {
            sendResponse(false, "Appointment not found.", null, 404);
        }

        $sql = "
            UPDATE appointments SET
                patient_name = :patient_name,
                patient_age = :patient_age,
                patient_nic = :patient_nic,
                patient_phone = :patient_phone,
                patient_address = :patient_address,
                medical_notes = :medical_notes,
                guardian_name = :guardian_name,
                guardian_phone = :guardian_phone,
                guardian_relation = :guardian_relation,
                care_service = :care_service,
                number_of_days = :number_of_days,
                caregiver_gender = :caregiver_gender,
                service_date = :service_date,
                service_time = :service_time,
                status = :status,
                updated_at = NOW()
            WHERE id = :id
        ";
        $stmt = $conn->prepare($sql);
        unset($appointment["user_id"]);
        $appointment["id"] = $id;
        $stmt->execute($appointment);

        sendResponse(true, "Appointment updated successfully.");
    }

    if ($method === "DELETE") {
        $data = getJsonInput();
        $id = $data["id"] ?? $_GET["id"] ?? null;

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

    sendResponse(false, "Request method is not allowed.", null, 405);
} catch (PDOException $e) {
    sendResponse(false, "Appointment operation failed.", null, 500);
}
?>
