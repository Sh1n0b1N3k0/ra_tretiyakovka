.PHONY: up down migrate test test-local lint shell

# Автотесты без Битрикса и Docker: PHP unit + standalone + JS (см. tests/README.md).
# Интеграционные на MySQL включаются переменной TEST_MYSQL_DSN.
test-local:
	php tests/run-all.php

up:
	docker compose up -d

down:
	docker compose down

migrate:
	docker compose exec app php /var/www/html/local/modules/sprint.migration/tools/migrate.php up

test:
	docker compose exec app ./vendor/bin/phpunit tests/

lint:
	docker compose exec app ./vendor/bin/phpcs --standard=PSR12 local/

shell:
	docker compose exec app bash
