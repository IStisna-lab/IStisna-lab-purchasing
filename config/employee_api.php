<?php

return [
    'enabled' => filter_var(env('EMPLOYEE_API_ENABLED', false), FILTER_VALIDATE_BOOL),
    'login_url' => (string) env('EMPLOYEE_API_LOGIN_URL', ''),
    'list_url' => (string) env('EMPLOYEE_API_LIST_URL', ''),
    'api_key' => (string) env('EMPLOYEE_API_KEY', ''),
    'api_key_header' => (string) env('EMPLOYEE_API_KEY_HEADER', 'X-API-KEY'),
    'timeout' => (int) env('EMPLOYEE_API_TIMEOUT', 5),
    'fallback_local' => filter_var(env('EMPLOYEE_API_FALLBACK_LOCAL', true), FILTER_VALIDATE_BOOL),
    'default_role' => (string) env('EMPLOYEE_API_DEFAULT_ROLE', 'pic'),
    'ttd_base_url' => rtrim((string) (env('EMPLOYEE_API_TTD_BASE_URL') ?: 'https://api-checkin.artimu.co.id'), '/'),
];
