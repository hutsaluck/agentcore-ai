#!/bin/sh
set -eu
umask 077
if [ ! -f .env ]; then
    cp .env.example .env
    php -r '
        $env = file_get_contents(".env");
        $secrets = [
            "APP_KEY" => "base64:".base64_encode(random_bytes(32)),
            "REVERB_APP_SECRET" => bin2hex(random_bytes(24)),
            "DB_PASSWORD" => bin2hex(random_bytes(24)),
            "DEMO_PASSWORD" => bin2hex(random_bytes(12)),
        ];
        foreach ($secrets as $key => $value) {
            $env = preg_replace("/^".$key."=.*$/m", $key."=".$value, $env);
        }
        file_put_contents(".env", $env);
    '
fi
