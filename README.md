# Flash-Sale Checkout System

A high-performance Laravel 12 API for handling flash-sale product checkouts with robust concurrency control, idempotent payment webhooks, and automatic hold expiry management.

## 🎯 Features

- **Concurrency Control**: Pessimistic locking prevents overselling under high load
- **Temporary Holds**: 2-minute reservations with automatic expiry
- **Idempotent Webhooks**: Safe duplicate webhook handling
- **Out-of-Order Safety**: Webhooks can arrive before order creation
- **Redis Caching**: Fast product reads with accurate stock calculations
- **Background Jobs**: Automatic expired hold release via queue workers
- **Comprehensive Testing**: Full test coverage for race conditions and edge cases

## 🏗️ Architecture

Built with **SOLID principles** and **clean code** practices:

- **Single Responsibility**: Separate services for Product, Hold, Order, and Payment logic
- **Dependency Injection**: All services injected via Laravel's container
- **Database Transactions**: ACID guarantees for all critical operations
- **Pessimistic Locking**: `lockForUpdate()` on products and holds
- **Structured Logging**: Full observability of concurrency events

## 📋 Requirements

- Docker & Docker Compose
- Git

## 🚀 Quick Start

### 1. Clone the Repository

```bash
git clone <repository-url>
cd flash-sale-checkout
```

### 2. Build and Start Docker Containers

```bash
# Build containers
docker-compose build

# Start services
docker-compose up -d

# Copy environment file
docker-compose exec app cp .env.docker .env

# Generate application key
docker-compose exec app php artisan key:generate

# Run migrations
docker-compose exec app php artisan migrate --seed
```

### 3. Verify Installation

```bash
# Check containers are running
docker-compose ps

# Check logs
docker-compose logs -f app
```

The API will be available at: `http://localhost:9000`  
The phpMyAdmin will be available at: `http://localhost:8080`

**phpMyAdmin Credentials:**
- Username: `root`
- Password: `root`
- Server: `db`

## 🔌 API Endpoints

### Get Product

```bash
GET /api/products/{id}
```

**Response:**
```json
{
  "data": {
    "id": 1,
    "name": "Flash Sale iPhone 15 Pro",
    "price": "999.99",
    "stock": 100,
    "available_stock": 95
  }
}
```

### Create Hold

```bash
POST /api/holds
Content-Type: application/json

{
  "product_id": 1,
  "quantity": 2
}
```

**Response:**
```json
{
  "data": {
    "hold_id": 123,
    "product_id": 1,
    "quantity": 2,
    "expires_at": "2024-01-15T14:30:00Z"
  }
}
```

### Create Order

```bash
POST /api/orders
Content-Type: application/json

{
  "hold_id": 123
}
```

**Response:**
```json
{
  "data": {
    "order_id": 456,
    "product_id": 1,
    "quantity": 2,
    "total_price": "1999.98",
    "status": "pending"
  }
}
```

### Payment Webhook

```bash
POST /api/payments/webhook
Content-Type: application/json

{
  "idempotency_key": "payment-unique-key-123",
  "order_id": 456,
  "status": "success",
  "payload": {
    "transaction_id": "txn_abc123"
  }
}
```

**Response:**
```json
{
  "data": {
    "success": true,
    "message": "Payment successful, order completed",
    "order_id": 456,
    "order_status": "paid"
  }
}
```

## 🧪 Running Tests

```bash
# Run all tests
docker-compose exec app php artisan test

# Run specific test suite
docker-compose exec app php artisan test --testsuite=Feature

# Run with coverage
docker-compose exec app php artisan test --coverage
```

### Test Coverage

- ✅ **Parallel hold attempts at stock boundary** - No overselling
- ✅ **Hold expiry returns availability** - Stock becomes available again
- ✅ **Webhook idempotency** - Same key repeated safely
- ✅ **Webhook out-of-order delivery** - Arrives before order creation
- ✅ **Complete order flow** - Hold → Order → Payment
- ✅ **Failed payment handling** - Order cancellation and hold release

## 📊 Viewing Logs and Metrics

### Application Logs

```bash
# Tail application logs
docker-compose logs -f app

# View specific service logs
docker-compose logs -f queue
docker-compose logs -f scheduler
```

### Key Log Events

- `Hold created successfully` - Track hold creation with timing
- `Order created from hold` - Order flow tracking
- `Payment webhook processed` - Webhook handling metrics
- `Expired holds released` - Background job execution

### Database Metrics

```bash
# Connect to MySQL
docker-compose exec db mysql -u laravel -psecret flash_sale

# Check active holds
SELECT COUNT(*) FROM holds WHERE status = 'active' AND expires_at > NOW();

# Check stock vs holds
SELECT p.name, p.stock, 
       COALESCE(SUM(h.quantity), 0) as held,
       p.stock - COALESCE(SUM(h.quantity), 0) as available
FROM products p
LEFT JOIN holds h ON h.product_id = p.id 
  AND h.status = 'active' 
  AND h.expires_at > NOW()
GROUP BY p.id;
```

## 🔒 Concurrency Guarantees

### Invariants Enforced

1. **No Overselling**: `SUM(active_holds.quantity) + SUM(paid_orders.quantity) ≤ product.stock`
2. **Hold Uniqueness**: Each hold can only be used once for an order
3. **Idempotency**: Duplicate webhooks don't change final state
4. **Atomicity**: All stock changes happen in database transactions

### Techniques Used

- **Pessimistic Locking**: `lockForUpdate()` on critical reads
- **Database Transactions**: All writes wrapped in `DB::transaction()`
- **Unique Constraints**: Idempotency keys enforced at database level
- **Retry Logic**: Webhook service waits for out-of-order orders
- **Status Checks**: Double-checking order status before processing

## 🔧 Configuration

### Environment Variables

Key configurations in `.env`:

```env
# Database
DB_CONNECTION=mysql
DB_HOST=db
DB_DATABASE=flash_sale

# Cache (Redis for production)
CACHE_STORE=redis
REDIS_HOST=redis

# Queue (Redis for production)
QUEUE_CONNECTION=redis

# Hold duration (in minutes)
HOLD_DURATION=2
```

### Scaling Considerations

- **Horizontal Scaling**: Multiple app containers behind load balancer
- **Queue Workers**: Scale `queue` service replicas for faster hold expiry
- **Database**: MySQL with InnoDB and proper indexing
- **Cache**: Redis for distributed caching across app instances

## 📁 Project Structure

```
app/
├── Http/
│   ├── Controllers/Api/     # API endpoint controllers
│   └── Requests/             # Form request validators
├── Models/                   # Eloquent models
├── Services/                 # Business logic (SOLID)
└── Jobs/                     # Background job classes

database/
├── migrations/               # Database schema
└── seeders/                  # Test data seeders

tests/
└── Feature/                  # Integration tests
    ├── ConcurrencyTest.php
    ├── PaymentWebhookTest.php
    ├── OrderFlowTest.php
    └── ProductTest.php

docker/                       # Docker configuration
└── docker-compose.yml        # Service orchestration
```

## 🐛 Troubleshooting

### Port Already in Use

```bash
# Change ports in docker-compose.yml
ports:
  - "8001:80"  # Change 8000 to 8001
```

### Database Connection Issues

```bash
# Restart database
docker-compose restart db

# Check database logs
docker-compose logs db
```

### Queue Not Processing

```bash
# Restart queue worker
docker-compose restart queue

# Check queue logs
docker-compose logs -f queue
```

## 📝 License

MIT License
