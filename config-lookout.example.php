<?php

// Lookout's server settings. Copy to config-lookout.php beside config.php (mode 640, owned by the
// web user) and fill in the values. Never commit the real file.
return [
    // Lookout's own database (the checker's), reachable from the forum's container
    'host' => 'LOOKOUT_DB_HOST',
    'port' => 3306,
    'database' => 'LOOKOUT_DB_NAME',
    'username' => 'LOOKOUT_DB_USER',
    'password' => 'LOOKOUT_DB_PASSWORD',

    // 32 random bytes, base64: seals Discord/webhook URLs. The checker needs the same key.
    'channel_key' => 'BASE64_32_BYTES',

    // where public status pages and badges are served
    'status_url' => 'https://status.example.com',

    // domains no member may add or verify (your own sites)
    'own_domains' => ['example.com'],
    // exact names Lookout staff may add without verification
    'self_hosts' => ['example.com', 'www.example.com'],

    // optional: plan limits (defaults in src/LookoutConfig.php)
    // 'limits' => ['free_monitors' => 5, 'pro_monitors' => 50, 'free_interval' => 300, 'pro_interval' => 60],
];
