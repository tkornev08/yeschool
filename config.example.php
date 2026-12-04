<?php
// Copy outside DOCUMENT_ROOT as yeschool-config.php, permissions 0600.
return [
 'enabled'=>false, 'legal_approved'=>false,
 'origin'=>'https://example.invalid', 'to'=>'recipient@example.invalid', 'from'=>'site@example.invalid',
 'rate_secret'=>'', // php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
 'rate_dir'=>'/absolute/private/path/rate', // mkdir, chmod 0700, writable by PHP
 'transport'=>'mail', // or smtp
 'smtp'=>['autoload'=>'/absolute/private/path/vendor/autoload.php','host'=>'smtp.example.invalid','port'=>587,'encryption'=>'tls','username'=>'','password'=>''],
];
