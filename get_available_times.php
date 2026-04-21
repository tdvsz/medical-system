<?php
require_once 'config/connect.php';

header('Content-Type: application/json');

$doctor_id = isset($_GET['doctor_id']) ? (int)$_GET['doctor_id'] : 0;
$date = isset($_GET['date']) ? $_GET['date'] : '';

if ($doctor_id === 0 || empty($date)) {
    echo json_encode([]);
    exit();
}

// Получаем настройки врача
$sql_doctor = "SELECT work_start_time, work_end_time, appointment_duration, break_start_time, break_end_time 
               FROM doctors WHERE doctor_id = ?";
$stmt_doctor = mysqli_prepare($connect, $sql_doctor);
mysqli_stmt_bind_param($stmt_doctor, "i", $doctor_id);
mysqli_stmt_execute($stmt_doctor);
$result_doctor = mysqli_stmt_get_result($stmt_doctor);
$doctor_settings = mysqli_fetch_assoc($result_doctor);

if (!$doctor_settings) {
    echo json_encode([]);
    exit();
}

// Получаем уже занятые записи
$booked_times = [];
$sql_booked = "SELECT appointment_time FROM appointments WHERE doctor_id = ? AND appointment_date = ?";
$stmt_booked = mysqli_prepare($connect, $sql_booked);
mysqli_stmt_bind_param($stmt_booked, "is", $doctor_id, $date);
mysqli_stmt_execute($stmt_booked);
$result_booked = mysqli_stmt_get_result($stmt_booked);

while ($row = mysqli_fetch_assoc($result_booked)) {
    $booked_times[] = substr($row['appointment_time'], 0, 5); // Format to HH:MM
}

// Генерируем доступные временные слоты
$available_slots = generateTimeSlots($doctor_settings, $booked_times);

echo json_encode($available_slots, JSON_UNESCAPED_UNICODE);

/**
 * Генерирует доступные временные слоты на основе настроек врача
 */
function generateTimeSlots($settings, $booked_times) {
    $work_start = strtotime($settings['work_start_time']);
    $work_end = strtotime($settings['work_end_time']);
    $duration = (int)$settings['appointment_duration'] * 60; // в секундах
    
    $break_start = $settings['break_start_time'] ? strtotime($settings['break_start_time']) : null;
    $break_end = $settings['break_end_time'] ? strtotime($settings['break_end_time']) : null;
    
    $slots = [];
    $current_time = $work_start;
    
    while ($current_time + $duration <= $work_end) {
        $slot_time = date('H:i', $current_time);
        
        // Проверяем, не попадает ли слот на перерыв
        $is_break_time = false;
        if ($break_start && $break_end) {
            $is_break_time = ($current_time >= $break_start && $current_time < $break_end) ||
                            ($current_time + $duration > $break_start && $current_time < $break_end);
        }
        
        if (!$is_break_time) {
            $slots[] = [
                'time' => $slot_time,
                'booked' => in_array($slot_time, $booked_times)
            ];
        }
        
        $current_time += $duration;
        
        // Если следующий слот попадает на перерыв, перескакиваем его
        if ($break_start && $break_end && $current_time >= $break_start && $current_time < $break_end) {
            $current_time = $break_end;
        }
    }
    
    return $slots;
}

mysqli_close($connect);
?>