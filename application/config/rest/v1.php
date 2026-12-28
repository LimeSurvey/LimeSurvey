<?php

$rest = [
    'v1' => [
        'title' => 'LimeSurvey V1',
        'description' => 'LimeSurvey V1 REST API',
        'tags' => [
            'survey' => [
                'name' => 'Survey',
                'description' => 'Survey',
            ],
            'question-attributes' => [
                'name' => 'Question Attributes',
                'description' => 'Question Attributes',
            ],
            'question-types' => [
                'name' => 'Question Types',
                'description' => 'Question Types',
            ],
            'auth' => [
                'name' => 'Auth',
                'description' => 'Auth',
            ],
            'session' => [
                'name' => 'Session',
                'description' => 'Session (deprecated - use auth)',
            ],
            'survey-group' => [
                'name' => 'Survey Group',
                'description' => 'Survey Group',
            ],
            'site-settings' => [
                'name' => 'Site Settings',
                'description' => 'Site Settings',
            ],
            'i18n' => [
                'name' => 'I18n',
                'description' => 'Translations',
            ],
            'version-info' => [
                'name' => 'Version Info',
                'description' => 'Version Info',
            ],
            'user' => [
                'name' => 'User',
                'description' => 'User',
            ],
            'upload' => [
                'name' => 'File Upload',
                'description' => 'File Upload',
            ],
            'label-sets' => [
                'name' => 'Label Sets',
                'description' => 'Label Sets',
            ],
        ]
    ]
];

return array_merge(
    $rest,
    include_once __DIR__ . '/v1/survey-responses.php',
    include_once __DIR__ . '/v1/statistics.php',
    include_once __DIR__ . '/v1/permissions.php',
    include_once __DIR__ . '/v1/survey.php',
    include_once __DIR__ . '/v1/auth.php',
    include_once __DIR__ . '/v1/survey-group.php',
    include_once __DIR__ . '/v1/user.php',
    include_once __DIR__ . '/v1/site-settings.php',
    include_once __DIR__ . '/v1/i18n.php',
    include_once __DIR__ . '/v1/file-upload.php',
    include_once __DIR__ . '/v1/version-info.php',
    include_once __DIR__ . '/v1/question-attributes.php',
    include_once __DIR__ . '/v1/label-sets.php',
    include_once __DIR__ . '/v1/question-types.php',
);
