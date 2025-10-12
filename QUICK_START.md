# Quick Start Guide

## 🚀 Start the Application

```bash
# Start all containers
docker compose up -d

# Check status
docker compose ps

# View logs
docker compose logs -f app
```

**Application URL:** http://localhost:9000  
**phpMyAdmin URL:** http://localhost:8080

---

## 🧪 Run Tests

```bash
# Run all tests
docker compose exec app php artisan test

# Run specific test suite
docker compose exec app php artisan test --testsuite=Feature

# Run specific test
docker compose exec app php artisan test --filter=ConcurrencyTest
```

---

## 🔧 Useful Commands

### Database

```bash
# Run migrations
docker compose exec app php artisan migrate

# Seed database
docker compose exec app php artisan db:seed

# Fresh migration with seed
docker compose exec app php artisan migrate:fresh --seed

# Connect to MySQL via CLI
docker compose exec db mysql -u laravel -psecret flash_sale

# Or use phpMyAdmin (GUI)
# Open: http://localhost:8080
# Server: db
# Username: root
# Password: root
```

### Cache

```bash
# Clear cache
docker compose exec app php artisan cache:clear

# Connect to Redis
docker compose exec redis redis-cli
```

### Logs

```bash
# App logs
docker compose logs -f app

# Queue worker logs
docker compose exec app tail -f storage/logs/laravel.log

# All services logs
docker compose logs -f
```

### Queue & Scheduler

```bash
# Process queue manually
docker compose exec app php artisan queue:work

# Run scheduler manually
docker compose exec app php artisan schedule:run
```

---

## 📊 Test API Endpoints

### 1. Get Product
```bash
curl http://localhost:9000/api/products/1 | jq
```

### 2. Create Hold
```bash
curl -X POST http://localhost:9000/api/holds \
  -H "Content-Type: application/json" \
  -d '{"product_id": 1, "quantity": 2}' | jq
```

### 3. Create Order
```bash
curl -X POST http://localhost:9000/api/orders \
  -H "Content-Type: application/json" \
  -d '{"hold_id": 1}' | jq
```

### 4. Payment Webhook
```bash
curl -X POST http://localhost:9000/api/payments/webhook \
  -H "Content-Type: application/json" \
  -d '{
    "idempotency_key": "test-'$(date +%s)'",
    "order_id": 1,
    "status": "success"
  }' | jq
```

---

## 🛑 Stop Application

```bash
# Stop all containers
docker compose down

# Stop and remove volumes
docker compose down -v
```

---

## 🐛 Troubleshooting

### Port Already in Use
Edit `docker-compose.yml` and change port 9000 to another port.

### Database Connection Failed
```bash
docker compose restart db
docker compose exec app php artisan migrate
```

### Queue Not Processing
```bash
docker compose restart queue
docker compose logs queue
```

### Clear Everything
```bash
docker compose down -v
docker compose build --no-cache
docker compose up -d
```

---

## 📈 Monitor System

### Check Active Holds
```bash
docker compose exec db mysql -u laravel -psecret flash_sale -e \
  "SELECT COUNT(*) FROM holds WHERE status='active' AND expires_at > NOW();"
```

### Check Orders
```bash
docker compose exec db mysql -u laravel -psecret flash_sale -e \
  "SELECT status, COUNT(*) FROM orders GROUP BY status;"
```

### Check Product Stock
```bash
docker compose exec db mysql -u laravel -psecret flash_sale -e \
  "SELECT id, name, stock FROM products;"
```
