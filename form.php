<?php
// Включаем отображение ошибок для отладки (можно убрать после отладки)
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Параметры подключения к БД (как в задании 3)
$db_host = 'localhost';
$db_name = 'u82089';
$db_user = 'u82089';
$db_pass = '4044723';

// Функция для перенаправления на ту же страницу с GET
function redirect_to_self($params = []) {
    $url = 'form.php';
    if (!empty($params)) {
        $url .= '?' . http_build_query($params);
    }
    header('Location: ' . $url);
    exit;
}

// ------------------- ОБРАБОТКА POST (отправка формы) -------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Получаем данные
    $input = [
        'full_name'   => trim($_POST['full_name'] ?? ''),
        'phone'       => trim($_POST['phone'] ?? ''),
        'email'       => trim($_POST['email'] ?? ''),
        'birth_date'  => $_POST['birth_date'] ?? '',
        'gender'      => $_POST['gender'] ?? '',
        'languages'   => $_POST['languages'] ?? [],
        'bio'         => trim($_POST['bio'] ?? ''),
        'agreement'   => isset($_POST['agreement']) ? 1 : 0,
    ];
    
    // Валидация с регулярными выражениями
    $errors = [];
    
    // 1. ФИО (только буквы, пробелы, дефисы, не более 150)
    if (!preg_match('/^[a-zA-Zа-яА-ЯёЁ\s\-]+$/u', $input['full_name']) || strlen($input['full_name']) > 150) {
        $errors['full_name'] = 'ФИО должно содержать только буквы, пробелы и дефисы (не более 150 символов).';
    }
    
    // 2. Телефон (допустим: цифры, +, -, пробелы, скобки; минимум 5 символов)
    if (!preg_match('/^[\+\d\s\-\(\)]{5,20}$/', $input['phone'])) {
        $errors['phone'] = 'Телефон должен содержать только цифры, +, -, пробелы и скобки (5-20 символов).';
    }
    
    // 3. Email
    if (!filter_var($input['email'], FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Введите корректный email адрес.';
    }
    
    // 4. Дата рождения
    $date = DateTime::createFromFormat('Y-m-d', $input['birth_date']);
    if (!$date || $date->format('Y-m-d') !== $input['birth_date']) {
        $errors['birth_date'] = 'Введите корректную дату рождения в формате ГГГГ-ММ-ДД.';
    }
    
    // 5. Пол
    if (!in_array($input['gender'], ['male', 'female', 'other'])) {
        $errors['gender'] = 'Выберите пол из предложенных вариантов.';
    }
    
    // 6. Языки (должен быть хотя бы один, каждый ID от 1 до 12)
    $allowed_lang_ids = range(1, 12);
    if (empty($input['languages'])) {
        $errors['languages'] = 'Выберите хотя бы один язык программирования.';
    } else {
        foreach ($input['languages'] as $lang_id) {
            if (!in_array((int)$lang_id, $allowed_lang_ids)) {
                $errors['languages'] = 'Выбран недопустимый язык программирования.';
                break;
            }
        }
    }
    
    // 7. Биография (не пустая, минимум 10 символов)
    if (strlen($input['bio']) < 10) {
        $errors['bio'] = 'Биография должна содержать не менее 10 символов.';
    }
    
    // 8. Согласие
    if ($input['agreement'] !== 1) {
        $errors['agreement'] = 'Вы должны подтвердить согласие с контрактом.';
    }
    
    // Если есть ошибки – сохраняем в Cookies и редирект
    if (!empty($errors)) {
        // Сохраняем ошибки в сессионное Cookie (удалится при закрытии браузера)
        setcookie('form_errors', json_encode($errors), 0, '/');
        // Сохраняем введённые данные, чтобы заполнить форму при перезагрузке
        setcookie('form_input', json_encode($input), 0, '/');
        redirect_to_self();
    }
    
    // --- Валидация пройдена: сохраняем в БД ---
    try {
        $pdo = new PDO("mysql:host=$db_host;dbname=$db_name;charset=utf8mb4", $db_user, $db_pass);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        
        $pdo->beginTransaction();
        
        // Вставка в основную таблицу
        $sql = "INSERT INTO vinokurov_applications (full_name, phone, email, birth_date, gender, bio, agreement) 
                VALUES (:full_name, :phone, :email, :birth_date, :gender, :bio, :agreement)";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':full_name'   => $input['full_name'],
            ':phone'       => $input['phone'],
            ':email'       => $input['email'],
            ':birth_date'  => $input['birth_date'],
            ':gender'      => $input['gender'],
            ':bio'         => $input['bio'],
            ':agreement'   => $input['agreement'],
        ]);
        $application_id = $pdo->lastInsertId();
        
        // Вставка языков
        $sql_lang = "INSERT INTO vinokurov_application_languages (application_id, language_id) VALUES (:app_id, :lang_id)";
        $stmt_lang = $pdo->prepare($sql_lang);
        foreach ($input['languages'] as $lang_id) {
            $stmt_lang->execute([
                ':app_id'  => $application_id,
                ':lang_id' => $lang_id,
            ]);
        }
        
        $pdo->commit();
        
        // Сохраняем успешные данные в Cookie на год (значения по умолчанию)
        setcookie('form_defaults', json_encode($input), time() + 365 * 86400, '/');
        
        // Удаляем временные Cookies (на случай, если они были)
        setcookie('form_errors', '', 1, '/');
        setcookie('form_input', '', 1, '/');
        
        // Редирект с параметром success для вывода сообщения
        redirect_to_self(['success' => 1]);
        
    } catch (PDOException $e) {
        // Ошибка БД – показываем сообщение (можно сохранить в ошибки)
        setcookie('form_errors', json_encode(['db' => 'Ошибка базы данных: ' . $e->getMessage()]), 0, '/');
        setcookie('form_input', json_encode($input), 0, '/');
        redirect_to_self();
    }
}

// ------------------- GET-запрос (отображение формы) -------------------
// Читаем Cookies
$defaults = [];   // значения по умолчанию (из прошлых успешных отправок)
$errors = [];     // ошибки после неудачной отправки
$input   = [];    // введённые пользователем данные (при ошибке)

if (isset($_COOKIE['form_defaults'])) {
    $defaults = json_decode($_COOKIE['form_defaults'], true);
}
if (isset($_COOKIE['form_errors'])) {
    $errors = json_decode($_COOKIE['form_errors'], true);
    // Удаляем Cookie с ошибками сразу после чтения
    setcookie('form_errors', '', 1, '/');
}
if (isset($_COOKIE['form_input'])) {
    $input = json_decode($_COOKIE['form_input'], true);
    setcookie('form_input', '', 1, '/');
}

// Итоговые значения для полей: приоритет – введённые при ошибке > дефолтные > пусто
function get_field_value($field, $input, $defaults) {
    if (isset($input[$field]) && $input[$field] !== '') {
        return htmlspecialchars($input[$field]);
    }
    if (isset($defaults[$field]) && $defaults[$field] !== '') {
        return htmlspecialchars($defaults[$field]);
    }
    return '';
}

// Для множественного выбора языков
function is_language_selected($lang_id, $input, $defaults) {
    $selected_langs = [];
    if (isset($input['languages']) && is_array($input['languages'])) {
        $selected_langs = $input['languages'];
    } elseif (isset($defaults['languages']) && is_array($defaults['languages'])) {
        $selected_langs = $defaults['languages'];
    }
    return in_array($lang_id, $selected_langs);
}

$success = isset($_GET['success']) && $_GET['success'] == 1;
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Анкета разработчика – задание 4</title>
    <style>
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #eef2f7;
            margin: 0;
            padding: 20px;
        }
        .container {
            max-width: 800px;
            margin: 0 auto;
            background: white;
            padding: 30px;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        h1 {
            text-align: center;
            color: #2c3e50;
        }
        .subtitle {
            text-align: center;
            color: #7f8c8d;
            margin-bottom: 30px;
        }
        .form-group {
            margin-bottom: 20px;
        }
        label {
            font-weight: 600;
            display: block;
            margin-bottom: 5px;
        }
        .required::after {
            content: " *";
            color: #e74c3c;
        }
        input, select, textarea {
            width: 100%;
            padding: 10px;
            border: 1px solid #bdc3c7;
            border-radius: 6px;
            font-size: 14px;
        }
        .input-error {
            border: 2px solid #e74c3c;
            background-color: #ffe6e6;
        }
        .error-message {
            color: #e74c3c;
            font-size: 13px;
            margin-top: 5px;
        }
        .radio-group {
            display: flex;
            gap: 15px;
            margin-top: 5px;
        }
        .radio-group label {
            font-weight: normal;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
        .checkbox-group {
            margin: 15px 0;
        }
        button {
            background: #27ae60;
            color: white;
            border: none;
            padding: 12px 25px;
            font-size: 16px;
            border-radius: 6px;
            cursor: pointer;
            width: 100%;
        }
        button:hover {
            background: #2ecc71;
        }
        .alert {
            padding: 12px;
            border-radius: 6px;
            margin-bottom: 20px;
        }
        .alert-success {
            background: #d5f5e3;
            color: #1e8449;
            border-left: 5px solid #27ae60;
        }
        .alert-error {
            background: #fadbd8;
            color: #c0392b;
            border-left: 5px solid #e74c3c;
        }
        hr {
            margin: 20px 0;
        }
    </style>
</head>
<body>
<div class="container">
    <h1>📝 Регистрационная анкета</h1>
    <div class="subtitle">Заполните все поля внимательно</div>

    <?php if ($success): ?>
        <div class="alert alert-success">✅ Данные успешно сохранены в базе!</div>
    <?php endif; ?>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-error">❌ При заполнении формы допущены ошибки. Исправьте их и отправьте снова.</div>
    <?php endif; ?>

    <form method="POST">
        <!-- ФИО -->
        <div class="form-group">
            <label for="full_name" class="required">ФИО</label>
            <input type="text" name="full_name" id="full_name" 
                   value="<?= get_field_value('full_name', $input, $defaults) ?>"
                   class="<?= isset($errors['full_name']) ? 'input-error' : '' ?>">
            <?php if (isset($errors['full_name'])): ?>
                <div class="error-message"><?= htmlspecialchars($errors['full_name']) ?></div>
            <?php endif; ?>
        </div>

        <!-- Телефон -->
        <div class="form-group">
            <label for="phone" class="required">Телефон</label>
            <input type="tel" name="phone" id="phone" 
                   value="<?= get_field_value('phone', $input, $defaults) ?>"
                   class="<?= isset($errors['phone']) ? 'input-error' : '' ?>">
            <?php if (isset($errors['phone'])): ?>
                <div class="error-message"><?= htmlspecialchars($errors['phone']) ?></div>
            <?php endif; ?>
        </div>

        <!-- Email -->
        <div class="form-group">
            <label for="email" class="required">E-mail</label>
            <input type="email" name="email" id="email" 
                   value="<?= get_field_value('email', $input, $defaults) ?>"
                   class="<?= isset($errors['email']) ? 'input-error' : '' ?>">
            <?php if (isset($errors['email'])): ?>
                <div class="error-message"><?= htmlspecialchars($errors['email']) ?></div>
            <?php endif; ?>
        </div>

        <!-- Дата рождения -->
        <div class="form-group">
            <label for="birth_date" class="required">Дата рождения</label>
            <input type="date" name="birth_date" id="birth_date" 
                   value="<?= get_field_value('birth_date', $input, $defaults) ?>"
                   class="<?= isset($errors['birth_date']) ? 'input-error' : '' ?>">
            <?php if (isset($errors['birth_date'])): ?>
                <div class="error-message"><?= htmlspecialchars($errors['birth_date']) ?></div>
            <?php endif; ?>
        </div>

        <!-- Пол -->
        <div class="form-group">
            <label class="required">Пол</label>
            <div class="radio-group">
                <label><input type="radio" name="gender" value="male" <?= get_field_value('gender', $input, $defaults) == 'male' ? 'checked' : '' ?>> Мужской</label>
                <label><input type="radio" name="gender" value="female" <?= get_field_value('gender', $input, $defaults) == 'female' ? 'checked' : '' ?>> Женский</label>
                <label><input type="radio" name="gender" value="other" <?= get_field_value('gender', $input, $defaults) == 'other' ? 'checked' : '' ?>> Другой</label>
            </div>
            <?php if (isset($errors['gender'])): ?>
                <div class="error-message"><?= htmlspecialchars($errors['gender']) ?></div>
            <?php endif; ?>
        </div>

        <!-- Любимые языки -->
        <div class="form-group">
            <label for="languages" class="required">Любимые языки программирования (можно несколько)</label>
            <select name="languages[]" id="languages" multiple size="6" class="<?= isset($errors['languages']) ? 'input-error' : '' ?>">
                <?php
                $lang_list = [
                    1 => 'Pascal', 2 => 'C', 3 => 'C++', 4 => 'JavaScript',
                    5 => 'PHP', 6 => 'Python', 7 => 'Java', 8 => 'Haskell',
                    9 => 'Clojure', 10 => 'Prolog', 11 => 'Scala', 12 => 'Go'
                ];
                foreach ($lang_list as $id => $name):
                    $selected = is_language_selected($id, $input, $defaults);
                ?>
                    <option value="<?= $id ?>" <?= $selected ? 'selected' : '' ?>><?= $name ?></option>
                <?php endforeach; ?>
            </select>
            <?php if (isset($errors['languages'])): ?>
                <div class="error-message"><?= htmlspecialchars($errors['languages']) ?></div>
            <?php endif; ?>
        </div>

        <!-- Биография -->
        <div class="form-group">
            <label for="bio" class="required">Биография</label>
            <textarea name="bio" id="bio" rows="5" class="<?= isset($errors['bio']) ? 'input-error' : '' ?>"><?= get_field_value('bio', $input, $defaults) ?></textarea>
            <?php if (isset($errors['bio'])): ?>
                <div class="error-message"><?= htmlspecialchars($errors['bio']) ?></div>
            <?php endif; ?>
        </div>

        <!-- Согласие -->
        <div class="checkbox-group">
            <label>
                <input type="checkbox" name="agreement" value="1" <?= get_field_value('agreement', $input, $defaults) == 1 ? 'checked' : '' ?>>
                Я ознакомлен(а) с контрактом и согласен(на)
            </label>
            <?php if (isset($errors['agreement'])): ?>
                <div class="error-message"><?= htmlspecialchars($errors['agreement']) ?></div>
            <?php endif; ?>
        </div>

        <button type="submit">💾 Сохранить</button>
    </form>
</div>
</body>
</html>