<?php

return [
    'required' => 'O campo :attribute é obrigatório.',
    'string' => 'O campo :attribute deve ser um texto.',
    'email' => 'Informe um e-mail válido.',
    'date' => 'Informe uma data válida.',
    'boolean' => 'Selecione uma opção válida.',
    'in' => 'A opção selecionada para :attribute é inválida.',
    'max' => [
        'string' => 'O campo :attribute deve ter no máximo :max caracteres.',
        'numeric' => 'O campo :attribute não deve ser maior que :max.',
        'file' => 'O arquivo não deve ter mais de :max KB.',
        'array' => 'Selecione no máximo :max itens.',
    ],
    'min' => [
        'string' => 'O campo :attribute deve ter pelo menos :min caracteres.',
        'numeric' => 'O campo :attribute deve ser pelo menos :min.',
        'file' => 'O arquivo deve ter pelo menos :min KB.',
        'array' => 'Selecione pelo menos :min itens.',
    ],
    'attributes' => [
        'email' => 'e-mail',
        'password' => 'senha',
    ],
];
