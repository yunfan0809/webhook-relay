#!/bin/sh
set -eu
docker compose up --build --wait --wait-timeout 210
docker compose run --rm --no-deps -e APP_ENV=testing -e CACHE_STORE=array -e DB_CONNECTION=sqlite -e DB_DATABASE=:memory: -e QUEUE_CONNECTION=sync api php artisan test
docker compose run --rm smoke
