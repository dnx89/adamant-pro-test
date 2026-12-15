#!/bin/sh
set -e

# Files written into the mounted project belong to whoever owns it on the host.
owner="$(stat -c '%u:%g' /app)"

if [ ! -d vendor ]; then
    su-exec "$owner" composer install --no-interaction --prefer-dist
fi

su-exec "$owner" bin/console cache:clear --no-interaction
su-exec "$owner" bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
su-exec "$owner" bin/console app:estimate:load /data/koshtorys.json
su-exec "$owner" bin/console app:team:load /data/komanda.json

if [ "$1" = "php-fpm" ]; then
    # The master stays root, so it can write its log to the container's stderr; the workers that
    # run the application take the owner's ids.
    printf '[www]\nuser = %s\ngroup = %s\n' "${owner%:*}" "${owner#*:}" > /usr/local/etc/php-fpm.d/zz-owner.conf
    exec "$@"
fi

exec su-exec "$owner" "$@"
