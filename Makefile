.PHONY: up down migrate test lint shell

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
