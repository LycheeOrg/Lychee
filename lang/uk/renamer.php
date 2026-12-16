<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Renamer Rules
    |--------------------------------------------------------------------------
    */

    // Page title
    'title' => 'Правила перейменування',

    // Modal titles
    'create_rule' => 'Створити правило перейменування',
    'edit_rule' => 'Редагувати правило перейменування',

    // Form fields
    'rule_name' => 'Назва правила',
    'description' => 'Опис',
    'pattern' => 'Шаблон',
    'replacement' => 'Заміна',
    'mode' => 'Режим',
    'order' => 'Порядок',
    'enabled' => 'Увімкнено',
    'photo_rule' => 'Правило застосовується до фото',
    'album_rule' => 'Правило застосовується до альбомів',

    // Form placeholders and help text
    'description_placeholder' => 'Необов’язковий опис того, що робить це правило',
    'pattern_help' => 'Шаблон для пошуку (напр. IMG_, DSC_)',
    'replacement_help' => 'Текст заміни (напр. Photo_, Camera_)',
    'order_help' => 'Менші числа обробляються першими (1 = найвищий пріоритет)',
    'enabled_help' => '(Під час перейменування застосовуються лише ввімкнені правила)',

    // Mode options
    'mode_first' => 'Перше входження',
    'mode_all' => 'Усі входження',
    'mode_regex' => 'Регулярний вираз',
    'mode_trim' => 'Обрізати пробіли',
    'mode_strtolower' => 'нижній регістр',
    'mode_strtoupper' => 'ВЕРХНІЙ РЕГІСТР',
    'mode_ucwords' => 'Кожне Слово З Великої',
    'mode_ucfirst' => 'Перша літера велика',

    'mode_first_description' => 'Замінити лише перше входження',
    'mode_all_description' => 'Замінити всі входження',
    'mode_regex_description' => 'Використовувати пошук за регулярним виразом',
    'mode_trim_description' => 'Обрізати пробіли',
    'mode_strtolower_description' => 'Перетворити рядок на нижній регістр',
    'mode_strtoupper_description' => 'Перетворити рядок на ВЕРХНІЙ РЕГІСТР',
    'mode_ucwords_description' => 'Писати кожне слово з великої літери',
    'mode_ucfirst_description' => 'Писати з великої лише першу літеру',

    'regex_help' => 'Використовуйте регулярні вирази для пошуку шаблонів. Наприклад, щоб замінити <code>IMG_1234.jpeg</code> на <code>1234_JPG.jpeg</code>, можна використати <code>/IMG_(\d+)/</code> як шаблон і <code>$1_JPG</code> як заміну. Більше пояснень і прикладів можна знайти за посиланнями нижче.',

    // Buttons
    'cancel' => 'Скасувати',
    'create' => 'Створити',
    'update' => 'Оновити',
    'create_first_rule' => 'Створіть своє перше правило',

    // Validation messages
    'rule_name_required' => 'Потрібно вказати назву правила',
    'pattern_required' => 'Потрібно вказати шаблон',
    'replacement_required' => 'Потрібно вказати заміну',
    'mode_required' => 'Потрібно вказати режим',
    'order_positive' => 'Порядок має бути додатним числом',

    // Success messages
    'rule_created' => 'Правило перейменування успішно створено',
    'rule_updated' => 'Правило перейменування успішно оновлено',
    'rule_deleted' => 'Правило перейменування успішно видалено',

    // Error messages
    'failed_to_create' => 'Не вдалося створити правило перейменування',
    'failed_to_update' => 'Не вдалося оновити правило перейменування',
    'failed_to_delete' => 'Не вдалося видалити правило перейменування',
    'failed_to_load' => 'Не вдалося завантажити правила перейменування',

    // List view
    'rules_count' => 'Правил: :count',
    'no_rules' => 'Правил перейменування не знайдено',
    'loading' => 'Завантаження правил перейменування...',
    'pattern_label' => 'Шаблон',
    'replace_with_label' => 'Замінити на',
    'photo' => 'Фото',
    'album' => 'Альбом',

    // Delete confirmation
    'confirm_delete_header' => 'Підтвердження видалення',
    'confirm_delete_message' => 'Ви впевнені, що хочете видалити правило «:rule»?',
    'delete' => 'Видалити',

    // Status messages
    'success' => 'Успішно',
    'error' => 'Помилка',

    // Placeholders
    'select_mode' => 'Виберіть режим перейменування',
    'execution_order' => 'Порядок виконання',

    // Test functionality
    'test_input_placeholder' => 'Введіть ім’я файлу, щоб перевірити правила перейменування (напр. IMG_1234.jpg)',
    'test_original' => 'Оригінал',
    'test_result' => 'Результат',
    'test_failed' => 'Не вдалося перевірити правила перейменування',
    'apply_photo_rules' => 'Застосувати правила для фото',
    'apply_album_rules' => 'Застосувати правила для альбомів',
];
