<?php
session_start();
require_once 'config/connect.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] != 'worker') {
    header("Location: about.php");
    exit();
}

$clinic_id = $_SESSION['user_clinic_id'];
$doctor_id = isset($_GET['doctor_id']) ? (int)$_GET['doctor_id'] : 0;

// Режим редактирования существующего врача
if ($doctor_id > 0) {
    // Проверяем, что врач принадлежит клинике работника
    $sql = "SELECT * FROM doctors WHERE doctor_id = ? AND clinic_id = ?";
    $stmt = mysqli_prepare($connect, $sql);
    mysqli_stmt_bind_param($stmt, "ii", $doctor_id, $clinic_id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $doctor = mysqli_fetch_assoc($result);
    
    if (!$doctor) {
        die("Врач не найден или у вас нет прав на его редактирование");
    }
} else {
    $doctor = null;
}

// Обработка формы
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullname = $_POST['fullname'];
    $specialty = $_POST['specialty'];
    $description = $_POST['description'];
    $experience = (int)$_POST['experience'];
    $work_start_time = $_POST['work_start_time'];
    $work_end_time = $_POST['work_end_time'];
    $appointment_duration = (int)$_POST['appointment_duration'];
    $break_start_time = !empty($_POST['break_start_time']) ? $_POST['break_start_time'] : null;
    $break_end_time = !empty($_POST['break_end_time']) ? $_POST['break_end_time'] : null;

    // Обработка фото
    $photo_url = $doctor ? $doctor['photo_url'] : null;
    if (isset($_FILES['photo']) && $_FILES['photo']['error'] == 0) {
        $allowed_types = ['image/jpeg', 'image/png', 'image/gif'];
        $file_type = $_FILES['photo']['type'];
        
        if (in_array($file_type, $allowed_types)) {
            $target_dir = "public/images/";
            $filename = uniqid() . '_' . basename($_FILES["photo"]["name"]);
            $target_file = $target_dir . $filename;
            
            if (move_uploaded_file($_FILES["photo"]["tmp_name"], $target_file)) {
                // Удаляем старое фото, если оно не дефолтное
                if ($photo_url && $photo_url != 'public/images/doctornone.png' && file_exists($photo_url)) {
                    unlink($photo_url);
                }
                $photo_url = $target_file;
            }
        }
    }

    if ($doctor_id > 0) {
        // Обновление существующего врача
        $update_sql = "UPDATE doctors SET fullname = ?, specialty = ?, description = ?, experience = ?, 
                       work_start_time = ?, work_end_time = ?, appointment_duration = ?, 
                       break_start_time = ?, break_end_time = ?, photo_url = ? 
                       WHERE doctor_id = ? AND clinic_id = ?";
        $stmt = mysqli_prepare($connect, $update_sql);
        mysqli_stmt_bind_param($stmt, "sssisssissii", $fullname, $specialty, $description, $experience, 
                               $work_start_time, $work_end_time, $appointment_duration, 
                               $break_start_time, $break_end_time, $photo_url, $doctor_id, $clinic_id);
    } else {
        // Добавление нового врача
        $insert_sql = "INSERT INTO doctors (clinic_id, fullname, specialty, description, experience, 
                       work_start_time, work_end_time, appointment_duration, 
                       break_start_time, break_end_time, photo_url) 
                       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt = mysqli_prepare($connect, $insert_sql);
        mysqli_stmt_bind_param($stmt, "isssisssiss", $clinic_id, $fullname, $specialty, $description, $experience,
                               $work_start_time, $work_end_time, $appointment_duration, 
                               $break_start_time, $break_end_time, $photo_url);
    }

    if (mysqli_stmt_execute($stmt)) {
        $_SESSION['message'] = $doctor_id ? "Данные врача обновлены" : "Врач успешно добавлен";
        header("Location: worker_doctors.php");
        exit();
    } else {
        $_SESSION['error'] = "Ошибка: " . mysqli_error($connect);
        header("Location: edit_doctor.php" . ($doctor_id ? "?doctor_id=" . $doctor_id : ""));
        exit();
    }
}

// Получаем информацию о клинике для отображения
$clinic_sql = "SELECT name FROM clinics WHERE clinic_id = ?";
$stmt_clinic = mysqli_prepare($connect, $clinic_sql);
mysqli_stmt_bind_param($stmt_clinic, "i", $clinic_id);
mysqli_stmt_execute($stmt_clinic);
$clinic_result = mysqli_stmt_get_result($stmt_clinic);
$clinic = mysqli_fetch_assoc($clinic_result);
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $doctor_id ? 'Редактирование врача' : 'Добавление врача'; ?> - МедПрофи</title>
    <link rel="stylesheet" href="public/styles/doctors.css">
    <style>
        .edit-form {
            max-width: 800px;
            margin: 0 auto;
            background: white;
            padding: 30px;
            border-radius: 10px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
        }
        .form-group {
            margin-bottom: 20px;
        }
        .form-group label {
            display: block;
            margin-bottom: 5px;
            font-weight: 500;
            color: #333;
        }
        .form-group input,
        .form-group textarea,
        .form-group select {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-size: 16px;
        }
        .form-group textarea {
            min-height: 100px;
            resize: vertical;
        }
        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }
        .image-preview {
            width: 200px;
            height: 250px;
            margin-bottom: 10px;
            border: 2px dashed #ddd;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
        }
        .image-preview img {
            max-width: 100%;
            max-height: 100%;
            object-fit: cover;
        }
        .time-inputs {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 10px;
        }
        .time-inputs input {
            width: 100%;
        }
        .btn-primary {
            background: #2c7fb8;
            color: white;
            border: none;
            padding: 12px 30px;
            border-radius: 5px;
            font-weight: 600;
            cursor: pointer;
            font-size: 16px;
            width: 100%;
            margin-top: 10px;
        }
        .btn-primary:hover {
            background: #1d5a8a;
        }
        .break-toggle {
            margin-top: 10px;
        }
        .break-fields {
            margin-top: 10px;
            padding: 15px;
            background: #f8f9fa;
            border-radius: 5px;
            display: none;
        }
        .break-fields.active {
            display: block;
        }
    </style>
</head>
<body>
    <header>
        <div class="container">
            <div class="header-content">
                <div class="logo">
                    <span class="logo-icon">🏥</span>
                    <h1><?php echo $doctor_id ? 'Редактирование врача' : 'Добавление врача'; ?></h1>
                </div>
                <nav class="nav-menu">
                    <ul>
                        <li><a href="worker.php">Талоны</a></li>
                        <li><a href="edit_clinic.php">Клиника</a></li>
                        <li><a href="worker_doctors.php">Врачи</a></li>
                        <li><a href="logout.php">Выйти</a></li>
                    </ul>
                </nav>
                <div class="user-info">
                    <span>Работник: <?php echo htmlspecialchars($_SESSION['user_fullname']); ?></span>
                </div>
                <button class="mobile-menu-btn" id="mobileMenuBtn">☰</button>
            </div>
        </div>
    </header>

    <main class="doctors-page">
        <div class="container">
            <div class="page-header">
                <h1><?php echo $doctor_id ? 'Редактирование данных врача' : 'Добавление нового врача'; ?></h1>
                <p>Клиника: <?php echo htmlspecialchars($clinic['name']); ?></p>
                <a href="worker_doctors.php" class="back-btn">← Назад к списку врачей</a>
            </div>

            <div class="edit-form">
                <?php if (isset($_SESSION['message'])): ?>
                    <div style="background: #d4edda; color: #155724; padding: 10px; border-radius: 5px; margin-bottom: 20px;">
                        <?php echo $_SESSION['message']; unset($_SESSION['message']); ?>
                    </div>
                <?php endif; ?>

                <?php if (isset($_SESSION['error'])): ?>
                    <div style="background: #f8d7da; color: #721c24; padding: 10px; border-radius: 5px; margin-bottom: 20px;">
                        <?php echo $_SESSION['error']; unset($_SESSION['error']); ?>
                    </div>
                <?php endif; ?>

                <form method="POST" enctype="multipart/form-data">
                    <div class="form-row">
                        <div class="form-group">
                            <label for="fullname">ФИО врача *</label>
                            <input type="text" id="fullname" name="fullname" 
                                   value="<?php echo $doctor ? htmlspecialchars($doctor['fullname']) : ''; ?>" required>
                        </div>

                        <div class="form-group">
                            <label for="specialty">Специальность *</label>
                            <input type="text" id="specialty" name="specialty" 
                                   value="<?php echo $doctor ? htmlspecialchars($doctor['specialty']) : ''; ?>" required>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="experience">Стаж (лет)</label>
                            <input type="number" id="experience" name="experience" min="0" 
                                   value="<?php echo $doctor ? $doctor['experience'] : '0'; ?>">
                        </div>

                        <div class="form-group">
                            <label for="appointment_duration">Длительность приема (минут) *</label>
                            <select id="appointment_duration" name="appointment_duration" required>
                                <option value="15" <?php echo ($doctor && $doctor['appointment_duration'] == 15) ? 'selected' : ''; ?>>15 мин</option>
                                <option value="30" <?php echo ($doctor && $doctor['appointment_duration'] == 30) ? 'selected' : ''; ?> <?php echo !$doctor ? 'selected' : ''; ?>>30 мин</option>
                                <option value="45" <?php echo ($doctor && $doctor['appointment_duration'] == 45) ? 'selected' : ''; ?>>45 мин</option>
                                <option value="60" <?php echo ($doctor && $doctor['appointment_duration'] == 60) ? 'selected' : ''; ?>>60 мин</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="description">Описание (образование, достижения)</label>
                        <textarea id="description" name="description"><?php echo $doctor ? htmlspecialchars($doctor['description']) : ''; ?></textarea>
                    </div>

                    <div class="form-group">
                        <label>Рабочие часы *</label>
                        <div class="time-inputs">
                            <div>
                                <label for="work_start_time">Начало работы</label>
                                <input type="time" id="work_start_time" name="work_start_time" 
                                       value="<?php echo $doctor ? substr($doctor['work_start_time'], 0, 5) : '09:00'; ?>" required>
                            </div>
                            <div>
                                <label for="work_end_time">Окончание работы</label>
                                <input type="time" id="work_end_time" name="work_end_time" 
                                       value="<?php echo $doctor ? substr($doctor['work_end_time'], 0, 5) : '17:00'; ?>" required>
                            </div>
                        </div>
                    </div>

                    <div class="form-group">
                        <div class="break-toggle">
                            <label>
                                <input type="checkbox" id="has_break" <?php echo ($doctor && $doctor['break_start_time']) ? 'checked' : ''; ?>>
                                Установить перерыв в работе
                            </label>
                        </div>
                        
                        <div class="break-fields <?php echo ($doctor && $doctor['break_start_time']) ? 'active' : ''; ?>" id="break_fields">
                            <div class="time-inputs">
                                <div>
                                    <label for="break_start_time">Начало перерыва</label>
                                    <input type="time" id="break_start_time" name="break_start_time" 
                                           value="<?php echo $doctor ? substr($doctor['break_start_time'], 0, 5) : '13:00'; ?>">
                                </div>
                                <div>
                                    <label for="break_end_time">Окончание перерыва</label>
                                    <input type="time" id="break_end_time" name="break_end_time" 
                                           value="<?php echo $doctor ? substr($doctor['break_end_time'], 0, 5) : '14:00'; ?>">
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="form-group">
                        <label>Фотография врача</label>
                        <div class="image-preview">
                            <?php if ($doctor && $doctor['photo_url']): ?>
                                <img src="<?php echo htmlspecialchars($doctor['photo_url']); ?>" alt="Текущее фото">
                            <?php else: ?>
                                <span>Нет фото</span>
                            <?php endif; ?>
                        </div>
                        <input type="file" name="photo" accept="image/*">
                        <small>Загрузите фото врача (JPG, PNG, GIF)</small>
                    </div>

                    <button type="submit" class="btn-primary">
                        <?php echo $doctor_id ? 'Сохранить изменения' : 'Добавить врача'; ?>
                    </button>
                </form>
            </div>
        </div>
    </main>

    <script>
        const mobileMenuBtn = document.getElementById('mobileMenuBtn');
        const navMenu = document.querySelector('.nav-menu');
        
        mobileMenuBtn.addEventListener('click', () => {
            navMenu.classList.toggle('active');
            mobileMenuBtn.classList.toggle('active');
        });

        // Предпросмотр изображения
        const photoInput = document.querySelector('input[name="photo"]');
        const photoPreview = document.querySelector('.image-preview');
        
        photoInput.addEventListener('change', function(e) {
            const file = e.target.files[0];
            if (file) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    photoPreview.innerHTML = `<img src="${e.target.result}" alt="Предпросмотр">`;
                }
                reader.readAsDataURL(file);
            }
        });

        // Управление перерывом
        const hasBreakCheckbox = document.getElementById('has_break');
        const breakFields = document.getElementById('break_fields');
        const breakStartInput = document.getElementById('break_start_time');
        const breakEndInput = document.getElementById('break_end_time');

        hasBreakCheckbox.addEventListener('change', function() {
            if (this.checked) {
                breakFields.classList.add('active');
                breakStartInput.required = true;
                breakEndInput.required = true;
            } else {
                breakFields.classList.remove('active');
                breakStartInput.required = false;
                breakEndInput.required = false;
                breakStartInput.value = '';
                breakEndInput.value = '';
            }
        });

        // Валидация времени перерыва
        function validateBreakTimes() {
            const start = breakStartInput.value;
            const end = breakEndInput.value;
            
            if (start && end) {
                if (start >= end) {
                    alert('Время окончания перерыва должно быть позже времени начала');
                    return false;
                }
            }
            return true;
        }

        // Валидация всей формы
        document.querySelector('form').addEventListener('submit', function(e) {
            if (!validateBreakTimes()) {
                e.preventDefault();
            }
        });
    </script>
</body>
</html>
<?php mysqli_close($connect); ?>