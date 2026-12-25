<?php

/** Validierungstexte (Glossar: docs/glossar.md). Bezeichnungen der Felder unter 'attributes'. */
return [
    'accepted' => 'Поле :attribute должно быть принято.',
    'array' => 'Поле :attribute должно быть списком.',
    'boolean' => 'Поле :attribute должно быть истиной или ложью.',
    'confirmed' => 'Подтверждение поля :attribute не совпадает.',
    'date' => 'Поле :attribute должно быть корректной датой.',
    'email' => 'Поле :attribute должно быть корректным адресом электронной почты.',
    'exists' => 'Выбранное значение поля :attribute недопустимо.',
    'in' => 'Выбранное значение поля :attribute недопустимо.',
    'integer' => 'Поле :attribute должно быть целым числом.',
    'regex' => 'Формат поля :attribute недопустим.',
    'required' => 'Поле :attribute обязательно для заполнения.',
    'string' => 'Поле :attribute должно быть текстом.',
    'unique' => 'Значение поля :attribute уже занято.',
    'uuid' => 'Поле :attribute должно быть корректным идентификатором.',
    'after' => 'Поле :attribute должно быть датой после :date.',
    'url' => 'Поле :attribute должно быть корректным адресом.',
    'max' => [
        'string' => 'Поле :attribute не должно быть длиннее :max симв.',
        'array' => 'Поле :attribute не должно содержать более :max элементов.',
    ],
    'min' => [
        'string' => 'Поле :attribute должно содержать не менее :min симв.',
        'array' => 'Поле :attribute должно содержать не менее :min элементов.',
    ],
    'attributes' => [
        'email' => 'адрес электронной почты',
        'password' => 'пароль',
        'name' => 'имя',
        'code' => 'код',
        'locale' => 'язык',
        'reason' => 'обоснование',
        'expires_at' => 'срок действия',
        'organization_ids' => 'заказчики',
        'roles' => 'роли',
        'role' => 'роль',
        'status' => 'статус',
        'slug' => 'идентификатор',
        'plan' => 'пакет лицензии',
    ],
];
