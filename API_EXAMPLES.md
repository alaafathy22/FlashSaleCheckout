# API Examples & Testing Guide

This document provides complete examples for testing the Flash-Sale Checkout API.

## Prerequisites

- The application should be running: `docker-compose up -d`
- Database seeded with products: `docker-compose exec app php artisan db:seed`

## Using cURL

### 1. Get Product Information

```bash
curl -X GET http://localhost:8000/api/products/1 \
  -H "Accept: application/json"
```

**Expected Response:**
```json
{
  "data": {
    "id": 1,
    "name": "Flash Sale iPhone 15 Pro",
    "description": "Limited edition iPhone 15 Pro with exclusive flash sale pricing. Only 100 units available!",
    "price": "999.99",
    "stock": 100,
    "available_stock": 100
  }
}
```

### 2. Create a Hold

```bash
curl -X POST http://localhost:8000/api/holds \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -d '{
    "product_id": 1,
    "quantity": 2
  }'
```

**Expected Response:**
```json
{
  "data": {
    "hold_id": 1,
    "product_id": 1,
    "quantity": 2,
    "expires_at": "2024-01-15T14:32:00.000000Z"
  }
}
```

### 3. Create an Order

```bash
# Use the hold_id from step 2
curl -X POST http://localhost:8000/api/orders \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -d '{
    "hold_id": 1
  }'
```

**Expected Response:**
```json
{
  "data": {
    "order_id": 1,
    "product_id": 1,
    "quantity": 2,
    "unit_price": "999.99",
    "total_price": "1999.98",
    "status": "pending",
    "created_at": "2024-01-15T14:30:00.000000Z"
  }
}
```

### 4. Process Payment Webhook (Success)

```bash
# Use the order_id from step 3
curl -X POST http://localhost:8000/api/payments/webhook \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -d '{
    "idempotency_key": "payment-test-'$(date +%s)'",
    "order_id": 1,
    "status": "success",
    "payload": {
      "transaction_id": "txn_abc123",
      "payment_method": "credit_card"
    }
  }'
```

**Expected Response:**
```json
{
  "data": {
    "success": true,
    "message": "Payment successful, order completed",
    "order_id": 1,
    "order_status": "paid"
  }
}
```

### 5. Check Order Status

```bash
curl -X GET http://localhost:8000/api/orders/1 \
  -H "Accept: application/json"
```

### 6. Process Payment Webhook (Failed)

```bash
curl -X POST http://localhost:8000/api/payments/webhook \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -d '{
    "idempotency_key": "payment-fail-'$(date +%s)'",
    "order_id": 2,
    "status": "failed",
    "payload": {
      "error": "Insufficient funds"
    }
  }'
```

## Testing Scenarios

### Scenario 1: Complete Successful Purchase

```bash
# Step 1: Get product
PRODUCT_ID=1
curl -s http://localhost:8000/api/products/$PRODUCT_ID | jq

# Step 2: Create hold
HOLD_RESPONSE=$(curl -s -X POST http://localhost:8000/api/holds \
  -H "Content-Type: application/json" \
  -d "{\"product_id\": $PRODUCT_ID, \"quantity\": 1}")
HOLD_ID=$(echo $HOLD_RESPONSE | jq -r '.data.hold_id')
echo "Hold ID: $HOLD_ID"

# Step 3: Create order
ORDER_RESPONSE=$(curl -s -X POST http://localhost:8000/api/orders \
  -H "Content-Type: application/json" \
  -d "{\"hold_id\": $HOLD_ID}")
ORDER_ID=$(echo $ORDER_RESPONSE | jq -r '.data.order_id')
echo "Order ID: $ORDER_ID"

# Step 4: Process payment
curl -s -X POST http://localhost:8000/api/payments/webhook \
  -H "Content-Type: application/json" \
  -d "{
    \"idempotency_key\": \"test-$(date +%s)\",
    \"order_id\": $ORDER_ID,
    \"status\": \"success\"
  }" | jq
```

### Scenario 2: Test Idempotency

```bash
# Send same webhook twice
IDEMPOTENCY_KEY="test-idempotent-$(date +%s)"

# First call
echo "First webhook call:"
curl -s -X POST http://localhost:8000/api/payments/webhook \
  -H "Content-Type: application/json" \
  -d "{
    \"idempotency_key\": \"$IDEMPOTENCY_KEY\",
    \"order_id\": 1,
    \"status\": \"success\"
  }" | jq

# Second call (duplicate)
echo "Second webhook call (duplicate):"
curl -s -X POST http://localhost:8000/api/payments/webhook \
  -H "Content-Type: application/json" \
  -d "{
    \"idempotency_key\": \"$IDEMPOTENCY_KEY\",
    \"order_id\": 1,
    \"status\": \"success\"
  }" | jq
```

### Scenario 3: Test Stock Depletion

```bash
# Try to hold more than available stock
PRODUCT_ID=1

# First, get current available stock
curl -s http://localhost:8000/api/products/$PRODUCT_ID | jq '.data.available_stock'

# Try to hold excessive quantity
curl -s -X POST http://localhost:8000/api/holds \
  -H "Content-Type: application/json" \
  -d "{
    \"product_id\": $PRODUCT_ID,
    \"quantity\": 10000
  }" | jq
```

### Scenario 4: Test Expired Hold

```bash
# Create a hold
HOLD_RESPONSE=$(curl -s -X POST http://localhost:8000/api/holds \
  -H "Content-Type: application/json" \
  -d '{"product_id": 1, "quantity": 1}')
HOLD_ID=$(echo $HOLD_RESPONSE | jq -r '.data.hold_id')

# Wait for expiry (2 minutes) or manually expire in database
echo "Wait 2 minutes for hold to expire..."
sleep 121

# Try to create order with expired hold
curl -s -X POST http://localhost:8000/api/orders \
  -H "Content-Type: application/json" \
  -d "{\"hold_id\": $HOLD_ID}" | jq
```

## Using Postman

### Import Collection

Create a Postman collection with these endpoints:

1. **Get Product**
   - Method: GET
   - URL: `http://localhost:8000/api/products/1`

2. **Create Hold**
   - Method: POST
   - URL: `http://localhost:8000/api/holds`
   - Body (JSON):
     ```json
     {
       "product_id": 1,
       "quantity": 2
     }
     ```

3. **Create Order**
   - Method: POST
   - URL: `http://localhost:8000/api/orders`
   - Body (JSON):
     ```json
     {
       "hold_id": {{hold_id}}
     }
     ```

4. **Payment Webhook**
   - Method: POST
   - URL: `http://localhost:8000/api/payments/webhook`
   - Body (JSON):
     ```json
     {
       "idempotency_key": "{{$guid}}",
       "order_id": {{order_id}},
       "status": "success"
     }
     ```

## Load Testing

### Using Apache Bench

```bash
# Test product endpoint
ab -n 1000 -c 10 http://localhost:8000/api/products/1

# Test hold creation (requires JSON)
# Create a post-data file first
echo '{"product_id":1,"quantity":1}' > hold.json

ab -n 100 -c 10 -p hold.json \
  -T 'application/json' \
  http://localhost:8000/api/holds
```

### Using wrk

```bash
# Install wrk first
# Test GET endpoint
wrk -t4 -c100 -d30s http://localhost:8000/api/products/1

# Test POST endpoint with Lua script
cat > hold.lua << 'EOF'
wrk.method = "POST"
wrk.body = '{"product_id":1,"quantity":1}'
wrk.headers["Content-Type"] = "application/json"
EOF

wrk -t4 -c100 -d30s -s hold.lua http://localhost:8000/api/holds
```

## Monitoring During Tests

### Watch Logs

```bash
# Terminal 1: App logs
docker-compose logs -f app

# Terminal 2: Queue worker logs
docker-compose logs -f queue

# Terminal 3: Database queries
docker-compose exec db mysql -u laravel -psecret flash_sale -e \
  "SELECT COUNT(*) as active_holds FROM holds WHERE status='active';"
```

### Check Metrics

```bash
# Active holds
docker-compose exec db mysql -u laravel -psecret flash_sale -e \
  "SELECT COUNT(*) FROM holds WHERE status='active' AND expires_at > NOW();"

# Total orders by status
docker-compose exec db mysql -u laravel -psecret flash_sale -e \
  "SELECT status, COUNT(*) as count FROM orders GROUP BY status;"

# Stock availability
docker-compose exec db mysql -u laravel -psecret flash_sale -e \
  "SELECT p.name, p.stock, 
   COALESCE(SUM(CASE WHEN h.status='active' AND h.expires_at > NOW() THEN h.quantity ELSE 0 END), 0) as held
   FROM products p
   LEFT JOIN holds h ON h.product_id = p.id
   GROUP BY p.id;"
```

## Error Scenarios

### Invalid Product ID

```bash
curl -X POST http://localhost:8000/api/holds \
  -H "Content-Type: application/json" \
  -d '{"product_id": 99999, "quantity": 1}'

# Expected: 422 Validation Error
```

### Invalid Quantity

```bash
curl -X POST http://localhost:8000/api/holds \
  -H "Content-Type: application/json" \
  -d '{"product_id": 1, "quantity": 0}'

# Expected: 422 Validation Error
```

### Missing Idempotency Key

```bash
curl -X POST http://localhost:8000/api/payments/webhook \
  -H "Content-Type: application/json" \
  -d '{"order_id": 1, "status": "success"}'

# Expected: 422 Validation Error
```

## Database Inspection

```bash
# Connect to database
docker-compose exec db mysql -u laravel -psecret flash_sale

# Useful queries:
SELECT * FROM products;
SELECT * FROM holds WHERE status = 'active';
SELECT * FROM orders WHERE status = 'pending';
SELECT * FROM payment_webhooks ORDER BY created_at DESC LIMIT 10;
```
