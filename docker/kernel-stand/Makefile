.PHONY: up install seed smoke down reset

up:
	docker compose up -d

install:
	python3 scripts/install-product.py

seed:
	docker compose exec -T php php -r 'try { require "/opt/stand-scripts/seed.php"; } catch (\Throwable $$e) { fwrite(STDERR, get_class($$e) . ": " . $$e->getMessage() . "\n" . $$e->getTraceAsString() . "\n"); exit(1); }'

smoke:
	python3 scripts/smoke-kernel.py

down:
	docker compose down

# Удаляет ТОЛЬКО тома compose-проекта enplus-kernel-stand и ставит стенд с нуля.
reset:
	docker compose down -v
	python3 scripts/install-product.py
