<?php
// Copy this file to config.php (or, better, to ../deptboard-config.php, one level ABOVE the
// web folder) and fill in the values. Never commit the real file to GitHub.
return [
    'hospital_name' => 'My Hospital',
    'base_url'      => 'https://board.example.com',   // no trailing slash, must be HTTPS
    'timezone'      => 'Africa/Addis_Ababa',

    'db' => [
        'host'    => 'localhost',
        'name'    => 'cpanelprefix_board',
        'user'    => 'cpanelprefix_boarduser',
        'pass'    => 'CHANGE_ME',
        'charset' => 'utf8mb4',
    ],

    // From @BotFather
    'bot_token'    => '123456:ABC-your-bot-token',
    'bot_username' => 'YourHospitalBoardBot',

    // Long random strings (at least 24 characters each). Generate with any password generator.
    'webhook_secret' => 'CHANGE_ME_LONG_RANDOM_STRING_1',
    'install_key'    => 'CHANGE_ME_LONG_RANDOM_STRING_2',

    // Your own numeric Telegram ID (ask @userinfobot). The first person to register with this ID
    // becomes Admin automatically. Everyone else needs approval.
    'first_admin_telegram_id' => 0,

    // Modules to load, in menu order. Add a new module = add its folder and list it here.
    'modules' => ['notices', 'consults', 'admin'],

    // Closed consults lose their initials + masked MRN after this many days (0 = never).
    'purge_patient_ref_days' => 30,

    // How long a Telegram login stays valid (seconds).
    'initdata_max_age' => 86400,

    // Used to bust the browser cache of the front-end files after an update.
    'version' => '1.0.0',
];
