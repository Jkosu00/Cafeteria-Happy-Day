<?php
return [
    'required'=>'El campo :attribute es obligatorio.','required_without'=>'Completa :attribute o :values.',
    'required_if'=>'El campo :attribute es obligatorio para esta acción.','in'=>'Selecciona una opción válida para :attribute.',
    'exists'=>'La selección de :attribute no está disponible en este expediente.',
    'date_format'=>'El campo :attribute debe corresponder al formato :format.','date'=>'Ingresa una fecha válida en :attribute.',
    'integer'=>'Ingresa un número entero en :attribute.','numeric'=>'Ingresa un número en :attribute.',
    'file'=>'Adjunta un archivo válido en :attribute.','mimes'=>'El archivo de :attribute debe ser de tipo :values.',
    'regex'=>'El campo :attribute tiene un formato inválido.','email'=>'Escribe un correo válido en :attribute.',
    'string'=>'Ingresa texto en :attribute.','array'=>'La selección de :attribute es inválida.',
    'min'=>['numeric'=>'El mínimo para :attribute es :min.','string'=>':attribute debe tener al menos :min caracteres.','array'=>'Selecciona al menos :min elementos para :attribute.'],
    'max'=>['numeric'=>'El máximo para :attribute es :max.','string'=>':attribute admite hasta :max caracteres.','array'=>':attribute admite hasta :max elementos.','file'=>'El tamaño máximo de :attribute es :max KB.'],
    'between'=>['numeric'=>':attribute debe estar entre :min y :max.'],
    'gt'=>['numeric'=>':attribute debe ser mayor que :value.'],'lte'=>['numeric'=>':attribute no puede superar :value.'],
    'distinct'=>'No repitas los valores de :attribute.','boolean'=>'La opción :attribute debe ser válida.',
];

