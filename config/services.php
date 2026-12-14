<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    // IA locale (Ollama) qui propose catégorie, priorité, résumé et réponse
    // pour chaque nouveau ticket. Désactivée tant que TICKET_AI_URL est vide.
    'ticket_ai' => [
        'url' => env('TICKET_AI_URL'),
        'model' => env('TICKET_AI_MODEL', 'qwen3:4b-instruct'),
        'timeout' => (int) env('TICKET_AI_TIMEOUT', 600),
        'queue' => env('TICKET_AI_QUEUE', 'ai'),
    ],

    // Application « Sauvegardes SQL Server » (sauvegardes-sql/), lue par l'intranet.
    'sauvegardes_sql' => [
        'base' => env('SAUVEGARDES_SQL_DB', 'C:\ProgramData\SauvegardesSQL\sauvegardes.sqlite'),
        'url' => env('SAUVEGARDES_SQL_URL', 'https://OUA-NM-INTRANET.neremining.com:8444'),
        'alerte_heures' => (int) env('SAUVEGARDES_SQL_ALERTE_HEURES', 36),
    ],

    // Archives du site web reçues par copie croisée (docs/SAUVEGARDE.md).
    'sauvegarde_site' => [
        'copies' => env('SAUVEGARDE_SITE_COPIES', 'C:\\Backups\\Copie-Site'),
        'prefixe' => 'site',
        // Jeton partagé avec le script Envoyer-Etat-Site.ps1 du serveur du site.
        'jeton' => env('SAUVEGARDE_SITE_JETON', ''),
    ],

    // Veeam Backup & Replication (OUA-NM-SQL). Édition Community : pas d'API REST, l'état des jobs
    // est envoyé par OUA-NM-SQL avec ce jeton. L'API REST (intranet:etat-veeam) sert aux éditions payantes.
    'veeam' => [
        'jeton' => env('VEEAM_JETON', ''),
        'url' => env('VEEAM_URL', ''),
        'utilisateur' => env('VEEAM_UTILISATEUR', ''),
        'mot_de_passe' => env('VEEAM_MOT_DE_PASSE', ''),
        // Certificat auto-signé de Veeam (PEM), seul reconnu pour la connexion.
        'certificat' => env('VEEAM_CERTIFICAT', ''),
        'version_api' => env('VEEAM_VERSION_API', '1.3-rev2'),
        'alerte_heures' => (int) env('VEEAM_ALERTE_HEURES', 36),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
