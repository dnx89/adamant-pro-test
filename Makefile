# Runs in the php container in the dev environment (where MakerBundle is) as the owner of backend/,
# so the files a command writes stay yours.
PHP = docker compose exec -e APP_ENV=dev -u "$$(stat -c %u:%g backend)" php

.PHONY: composer console test

composer:
	$(PHP) composer $(c)

console:
	$(PHP) bin/console $(c)

test:
	$(PHP) composer test

php:
	$(PHP) $(c)