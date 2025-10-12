# Postman Collection Guide

## 📦 Files Included

1. **Flash-Sale-Checkout.postman_collection.json** - المجموعة الكاملة للـ API
2. **Flash-Sale-Checkout.postman_environment.json** - البيئة المحلية مع المتغيرات

---

## 🚀 How to Import

### Step 1: Import Collection
1. افتح Postman
2. اضغط على **Import**
3. اسحب ملف `Flash-Sale-Checkout.postman_collection.json`
4. اضغط **Import**

### Step 2: Import Environment
1. اضغط على **Import** مرة أخرى
2. اسحب ملف `Flash-Sale-Checkout.postman_environment.json`
3. اضغط **Import**

### Step 3: Select Environment
1. في أعلى يمين Postman، اختر **Flash-Sale Checkout - Local** من القائمة المنسدلة

---

## 📋 Collection Structure

### 1️⃣ Products (4 requests)
- ✅ Get Product 1 - iPhone 15 Pro
- ✅ Get Product 2 - Samsung Galaxy S24
- ✅ Get Product 3 - MacBook Pro M3
- ❌ Get Non-Existent Product (Error Test)

### 2️⃣ Holds (5 requests)
- ✅ Create Hold - 2 Units
- ✅ Create Hold - 5 Units
- ❌ Create Hold - Excessive Quantity (Should Fail)
- ❌ Create Hold - Invalid Product (Should Fail)
- ❌ Create Hold - Zero Quantity (Should Fail)

### 3️⃣ Orders (3 requests)
- ✅ Create Order from Hold
- ✅ Get Order Details
- ❌ Create Order - Invalid Hold (Should Fail)

### 4️⃣ Payment Webhooks (3 requests)
- ✅ Payment Webhook - Success
- ✅ Payment Webhook - Failed
- ✅ Payment Webhook - Duplicate (Test Idempotency)

### 5️⃣ Complete Flow (6 requests - Execute in order)
- Step 1: Get Product Info
- Step 2: Create Hold
- Step 3: Verify Stock Reduced
- Step 4: Create Order
- Step 5: Process Payment
- Step 6: Verify Order Paid

---

## 🎯 Test Data

### Products (Seeded)
```json
Product 1: iPhone 15 Pro (Stock: 100, Price: $999.99)
Product 2: Samsung Galaxy S24 Ultra (Stock: 50, Price: $1199.99)
Product 3: MacBook Pro M3 (Stock: 30, Price: $1999.99)
```

### Test Scenarios

#### ✅ Successful Purchase Flow
```
1. GET /api/products/1
2. POST /api/holds (product_id: 1, quantity: 2)
3. POST /api/orders (hold_id: from step 2)
4. POST /api/payments/webhook (order_id: from step 3, status: success)
```

#### ❌ Failed Purchase Flow
```
1-3. Same as above
4. POST /api/payments/webhook (order_id: from step 3, status: failed)
Result: Order cancelled, hold released
```

---

## 🔄 Environment Variables

المتغيرات التي يتم تحديثها تلقائياً:

| Variable | Description | Auto-Set |
|----------|-------------|----------|
| `base_url` | URL الأساسي للـ API | ❌ Manual |
| `hold_id` | آخر Hold تم إنشاؤه | ✅ Auto |
| `order_id` | آخر Order تم إنشاؤه | ✅ Auto |
| `product_id` | المنتج المستخدم | ✅ Auto |
| `quantity` | الكمية | ✅ Auto |
| `order_product_id` | Product ID للطلب | ✅ Auto |

---

## 📝 Usage Examples

### Example 1: Quick Test
1. اذهب إلى **Complete Flow** folder
2. اضغط **Run** على المجلد
3. اختر جميع الطلبات
4. اضغط **Run Flash-Sale Checkout**
5. شاهد النتائج

### Example 2: Manual Testing
1. افتح **Products** → **Get Product 1**
2. اضغط **Send**
3. تحقق من الاستجابة
4. افتح **Holds** → **Create Hold - 2 Units**
5. اضغط **Send**
6. لاحظ أن `hold_id` تم حفظه تلقائياً
7. افتح **Orders** → **Create Order from Hold**
8. اضغط **Send** (سيستخدم `hold_id` المحفوظ)

### Example 3: Idempotency Test
1. افتح **Payment Webhooks** → **Duplicate**
2. اضغط **Send**
3. انسخ الـ `idempotency_key` من الطلب
4. اضغط **Send** مرة أخرى
5. لاحظ الاستجابة تشير إلى `duplicate: true`

---

## 🧪 Automated Tests

بعض الطلبات تحتوي على اختبارات تلقائية في تبويب **Tests**:

### Complete Flow Tests
```javascript
✓ Product exists
✓ Has available stock
✓ Hold created successfully
✓ Available stock reduced
✓ Order created successfully
✓ Payment processed successfully
✓ Order status is paid
```

لعرض النتائج:
1. اضغط **Run Collection**
2. اختر المجلد المطلوب
3. اضغط **Run**
4. شاهد النتائج مع ✓ أو ✗

---

## 🎨 Dynamic Variables

Postman توفر متغيرات ديناميكية:

| Variable | Example | Usage |
|----------|---------|-------|
| `{{$guid}}` | Unique GUID | Idempotency keys |
| `{{$timestamp}}` | Current timestamp | Transaction IDs |
| `{{$randomInt}}` | Random integer | Test data |

---

## 🔍 Tips & Tricks

### Tip 1: Collection Runner
قم بتشغيل جميع الطلبات بترتيب:
- اضغط على **...** بجانب Collection name
- اختر **Run collection**
- حدد الطلبات
- اضغط **Run**

### Tip 2: Save Responses
احفظ الاستجابات كأمثلة:
- بعد إرسال طلب ناجح
- اضغط **Save Response** → **Save as example**
- مفيد للرجوع إليها لاحقاً

### Tip 3: Pre-request Scripts
يمكنك إضافة scripts قبل الطلب:
```javascript
// مثال: تعيين timestamp
pm.environment.set("current_time", Date.now());
```

### Tip 4: Console Debugging
افتح Postman Console للتفاصيل:
- View → Show Postman Console
- شاهد جميع الطلبات والاستجابات

---

## 🚨 Common Issues

### Issue 1: Connection Refused
```
Error: connect ECONNREFUSED
```
**الحل:**
```bash
docker compose ps  # تأكد من تشغيل الـ containers
```

### Issue 2: 404 Not Found
```
"message": "Not Found"
```
**الحل:**
- تحقق من الـ URL في Environment
- يجب أن يكون: `http://localhost:9000`

### Issue 3: Variables Not Set
```
hold_id is undefined
```
**الحل:**
- تأكد من اختيار Environment الصحيح
- قم بتشغيل الطلبات بالترتيب

---

## 📊 Expected Results

### Successful Requests (200/201)
```json
{
  "data": {
    // Response data
  }
}
```

### Error Requests (400/404/422)
```json
{
  "error": "Error message",
  "message": "Detailed error"
}
```

---

## 🎓 Learning Examples

### Example: Test Concurrency
1. افتح **Create Hold - 2 Units**
2. اضغط **Send** عدة مرات بسرعة
3. بعض الطلبات ستفشل عند نفاد المخزون
4. هذا يثبت عمل Concurrency Control

### Example: Test Hold Expiry
1. أنشئ Hold
2. انتظر دقيقتين
3. حاول إنشاء Order من الـ Hold
4. يجب أن يفشل لأن الـ Hold انتهى

---

## 📞 Support

إذا واجهت مشاكل:
1. تحقق من الـ logs: `docker compose logs -f app`
2. تحقق من الـ database: انظر `QUICK_START.md`
3. أعد تشغيل الـ containers: `docker compose restart`

---

## ✨ Quick Commands

```bash
# Start application
docker compose up -d

# View logs
docker compose logs -f app

# Check database
docker compose exec db mysql -u laravel -psecret flash_sale

# Run tests
docker compose exec app php artisan test
```

---

**Happy Testing! 🚀**
