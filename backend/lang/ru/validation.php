<?php

return [
    'confirmed' => 'Пароли не совпадают.',
    'email' => 'Введите корректный адрес электронной почты.',
    'required' => 'Поле «:attribute» обязательно для заполнения.',
    'string' => 'Поле «:attribute» должно быть текстом.',
    'array' => 'Поле «:attribute» должно быть списком.',
    'list' => 'Поле «:attribute» должно быть списком.',
    'distinct' => 'Значения поля «:attribute» должны быть уникальными.',
    'boolean' => 'Поле «:attribute» должно принимать логическое значение.',
    'unique' => 'Такое значение поля «:attribute» уже используется.',
    'max' => [
        'numeric' => 'Поле «:attribute» не должно быть больше :max.',
        'string' => 'Поле «:attribute» не должно содержать больше :max символов.',
        'array' => 'Поле «:attribute» не должно содержать больше :max элементов.',
    ],
    'min' => [
        'numeric' => 'Поле «:attribute» должно быть не меньше :min.',
        'string' => 'Поле «:attribute» должно содержать не менее :min символов.',
    ],
    'integer' => 'Поле «:attribute» должно быть целым числом.',
    'in' => 'Выбрано недопустимое значение поля «:attribute».',
    'attributes' => [
        'name' => 'имя',
        'email' => 'электронная почта',
        'password' => 'пароль',
        'size' => 'размер',
        'mime_type' => 'тип файла',
        'object_key' => 'ключ объекта',
        'bio' => 'о себе',
        'favorite_artist' => 'любимый исполнитель',
        'favorite_genres' => 'любимые жанры',
        'favorite_genres.*' => 'любимые жанры',
        'profile_theme' => 'обложка',
        'avatar_key' => 'аватар',
        'is_profile_public' => 'видимость профиля',
    ],
];
