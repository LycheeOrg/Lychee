<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Fix-tree Page
    |--------------------------------------------------------------------------
    */
    'title' => 'Обслуговування',
    'intro' => 'Ця сторінка дає змогу вручну змінювати порядок альбомів і виправляти їх.<br />Перед будь-якими змінами наполегливо радимо ознайомитися зі структурою дерева Nested Set.',
    'warning' => 'Тут ви справді можете зламати свою інсталяцію Lychee, змінюйте значення на власний ризик.',
    'help' => [
        'header' => 'Довідка',
        'hover' => 'Наведіть курсор на ідентифікатори чи назви, щоб підсвітити пов’язані альбоми.',
        'left' => '<span class="text-muted-color-emphasis font-bold">Left</span>',
        'right' => '<span class="text-muted-color-emphasis font-bold">Right</span>',
        'convenience' => 'Для зручності кнопки <i class="pi pi-angle-up" ></i> та <i class="pi pi-angle-down" ></i> дають змогу змінювати значення %s і %s відповідно на +1 та -1 з поширенням.',
        'left-right-warn' => 'Позначки <i class="text-warning-600 pi pi-chevron-circle-left" ></i> та <i class="text-warning-600 pi pi-chevron-circle-right" ></i> означають, що значення %s (і відповідно %s) десь дублюється.',
        'parent-marked' => 'Позначений <span class="font-bold text-danger-600">Parent Id</span> означає, що %s і %s не відповідають структурі дерева Nested Set. Відредагуйте або <span class="font-bold text-danger-600">Parent Id</span>, або значення %s/%s.',
        'slowness' => 'За великої кількості альбомів ця сторінка працюватиме повільно.',
    ],
    'buttons' => [
        'reset' => 'Скинути',
        'check' => 'Перевірити',
        'apply' => 'Застосувати',
    ],
    'no-changes' => 'Немає змін для застосування.',
    'table' => [
        'title' => 'Назва',
        'left' => 'Left',
        'right' => 'Right',
        'id' => 'Id',
        'parent' => 'Parent Id',
    ],
    'errors' => [
        'invalid' => 'Недійсне дерево!',
        'invalid_details' => 'Ми не застосовуємо це, оскільки стан гарантовано буде пошкодженим.',
        'invalid_left' => 'Альбом %s має недійсне значення left.',
        'invalid_right' => 'Альбом %s має недійсне значення right.',
        'invalid_left_right' => 'Альбом %s має недійсні значення left/right. Left має бути строго меншим за right: %s < %s.',
        'duplicate_left' => 'Альбом %s має повторюване значення left %s.',
        'duplicate_right' => 'Альбом %s має повторюване значення right %s.',
        'parent' => 'Альбом %s має неочікуваний ідентифікатор батьківського альбому %s.',
        'unknown' => 'Альбом %s має невідому помилку.',
    ],
];
