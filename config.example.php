<?php
// Venturi's settings for this server. The installer writes config.php for you; this file shows
// what it holds. Copy it to config.php only if you set Venturi up by hand.
// Keep config.php private: APP_KEY unlocks the payment keys Venturi stores.

define('DB_HOST', '127.0.0.1');      // or a socket path like /run/mysqld/mysqld.sock
define('DB_PORT', 3306);
define('DB_NAME', 'venturi');
define('DB_USER', 'venturi');
define('DB_PASS', '');
define('APP_KEY', '');               // 32 random bytes, base64: php -r "echo base64_encode(random_bytes(32));"

// define('APP_URL', 'https://shop.example.com');   // when the address can't be worked out on its own
// define('TRUST_PROXY', true);                      // behind Cloudflare or a load balancer
// define('FORCE_HTTPS', true);                      // always make https:// links
// define('DEBUG', false);                           // show error details (never on a live shop)

// A public demo of Studio (docs/DEMO.md): each visitor gets a demo store of their own, removed after an hour.
// define('DEMO_MODE', true);
// define('DEMO_MINUTES', 60);                       // how long a demo store lives
// define('DEMO_MAX', 200);                          // how many demo stores may run at once
