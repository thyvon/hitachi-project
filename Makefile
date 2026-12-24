.PHONY: help prod prod-build prod-up prod-down prod-logs stop status logs shell-api shell-web migrate seed optimize cache-clear fix-permissions

PROD_COMPOSE = docker compose --env-file .env.production -f docker-compose.prod.yml

# Default target
help: ## Show this help message
	@echo "Usage: make [command]"
	@echo ""
	@echo "Commands:"
	@grep -E '^[a-zA-Z_-]+:.*?## .*$$' $(MAKEFILE_LIST) | sort | awk 'BEGIN {FS = ":.*?## "}; {printf "\033[36m%-20s\033[0m %s\n", $$1, $$2}'

# Production Commands
prod: ## Build and start production (https://hitachi.systemsolution.online)
	@test -f .env.production || (echo "Error: .env.production not found. Copy .env.production.example and fill in values." && exit 1)
	$(PROD_COMPOSE) up -d --build
	@echo "Production environment started!"
	@echo "Application: https://hitachi.systemsolution.online"

prod-build: ## Rebuild production images
	$(PROD_COMPOSE) build

prod-up: ## Start production services
	$(PROD_COMPOSE) up -d

prod-down: ## Stop production services
	$(PROD_COMPOSE) down

prod-logs: ## Show production logs
	$(PROD_COMPOSE) logs -f

# Stop / status / logs
stop: ## Stop all containers (dev + prod)
	docker compose down
	$(PROD_COMPOSE) down 2>/dev/null || true

status: ## Show container status
	docker compose ps 2>/dev/null || true
	@echo ""
	$(PROD_COMPOSE) ps 2>/dev/null || true

logs: ## Show development logs
	docker compose logs -f

# Shell Commands
shell-api: ## Access the production API container shell
	$(PROD_COMPOSE) exec api sh

shell-web: ## Access the production web container shell
	$(PROD_COMPOSE) exec web sh

# Database Commands (production)
migrate: ## Run database migrations (production)
	$(PROD_COMPOSE) exec api php artisan migrate --force

seed: ## Seed the database — first deploy only (admin@hitachi.local)
	$(PROD_COMPOSE) exec api php artisan db:seed --force

# Laravel Commands (production)
optimize: ## Cache config/routes/views for production
	$(PROD_COMPOSE) exec api php artisan optimize

cache-clear: ## Clear all caches
	$(PROD_COMPOSE) exec api php artisan cache:clear
	$(PROD_COMPOSE) exec api php artisan config:clear
	$(PROD_COMPOSE) exec api php artisan route:clear
	$(PROD_COMPOSE) exec api php artisan view:clear

fix-permissions: ## Fix storage/bootstrap ownership inside the API container
	$(PROD_COMPOSE) exec api chown -R www-data:www-data storage bootstrap/cache
