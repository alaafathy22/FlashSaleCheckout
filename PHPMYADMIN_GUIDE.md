# phpMyAdmin Guide - Flash-Sale Checkout

## 🎯 Access Information

**URL:** http://localhost:8080  
**Server:** db  
**Username:** root  
**Password:** root  

---

## 🚀 Quick Start

### 1. Open phpMyAdmin
افتح المتصفح واذهب إلى:
```
http://localhost:8080
```

### 2. Login
- **Server:** db (already set)
- **Username:** root
- **Password:** root
- اضغط **Go**

### 3. Select Database
من القائمة اليسارية، اختر:
```
flash_sale
```

---

## 📊 Database Tables

### Products
عرض جميع المنتجات:
```sql
SELECT * FROM products;
```

الأعمدة:
- `id` - Product ID
- `name` - اسم المنتج
- `description` - الوصف
- `price` - السعر
- `stock` - المخزون الفعلي
- `created_at`, `updated_at`

### Holds
عرض جميع الحجوزات:
```sql
SELECT * FROM holds ORDER BY created_at DESC;
```

الأعمدة:
- `id` - Hold ID
- `product_id` - المنتج المحجوز
- `quantity` - الكمية
- `status` - (active, expired, consumed, released)
- `expires_at` - وقت انتهاء الحجز

### Orders
عرض جميع الطلبات:
```sql
SELECT * FROM orders ORDER BY created_at DESC;
```

الأعمدة:
- `id` - Order ID
- `product_id` - المنتج
- `hold_id` - الحجز المستخدم
- `quantity` - الكمية
- `unit_price` - سعر الوحدة
- `total_price` - السعر الإجمالي
- `status` - (pending, paid, cancelled)

### Payment Webhooks
عرض جميع الـ webhooks:
```sql
SELECT * FROM payment_webhooks ORDER BY created_at DESC;
```

الأعمدة:
- `id` - Webhook ID
- `idempotency_key` - مفتاح التفرد
- `order_id` - الطلب المرتبط
- `status` - (success, failed)
- `payload` - البيانات الكاملة
- `processed_at` - وقت المعالجة

---

## 🔍 Useful Queries

### 1. Active Holds
عرض الحجوزات النشطة فقط:
```sql
SELECT h.id, p.name, h.quantity, h.expires_at
FROM holds h
JOIN products p ON h.product_id = p.id
WHERE h.status = 'active' 
  AND h.expires_at > NOW()
ORDER BY h.expires_at ASC;
```

### 2. Available Stock per Product
حساب المخزون المتاح لكل منتج:
```sql
SELECT 
    p.id,
    p.name,
    p.stock AS total_stock,
    COALESCE(SUM(CASE 
        WHEN h.status = 'active' AND h.expires_at > NOW() 
        THEN h.quantity 
        ELSE 0 
    END), 0) AS held_quantity,
    p.stock - COALESCE(SUM(CASE 
        WHEN h.status = 'active' AND h.expires_at > NOW() 
        THEN h.quantity 
        ELSE 0 
    END), 0) AS available_stock
FROM products p
LEFT JOIN holds h ON p.id = h.product_id
GROUP BY p.id;
```

### 3. Orders with Products
عرض الطلبات مع أسماء المنتجات:
```sql
SELECT 
    o.id AS order_id,
    p.name AS product_name,
    o.quantity,
    o.total_price,
    o.status,
    o.created_at
FROM orders o
JOIN products p ON o.product_id = p.id
ORDER BY o.created_at DESC;
```

### 4. Payment Success Rate
نسبة نجاح الدفع:
```sql
SELECT 
    status,
    COUNT(*) AS count,
    ROUND(COUNT(*) * 100.0 / (SELECT COUNT(*) FROM payment_webhooks), 2) AS percentage
FROM payment_webhooks
GROUP BY status;
```

### 5. Revenue by Product
الإيرادات لكل منتج:
```sql
SELECT 
    p.name,
    COUNT(o.id) AS total_orders,
    SUM(o.quantity) AS total_quantity,
    SUM(o.total_price) AS total_revenue
FROM orders o
JOIN products p ON o.product_id = p.id
WHERE o.status = 'paid'
GROUP BY p.id, p.name
ORDER BY total_revenue DESC;
```

### 6. Expired Holds
الحجوزات المنتهية:
```sql
SELECT 
    h.id,
    p.name,
    h.quantity,
    h.expires_at,
    TIMESTAMPDIFF(MINUTE, h.expires_at, NOW()) AS expired_minutes_ago
FROM holds h
JOIN products p ON h.product_id = p.id
WHERE h.status = 'active' 
  AND h.expires_at < NOW()
ORDER BY h.expires_at DESC;
```

### 7. Duplicate Webhooks Detection
كشف الـ webhooks المكررة:
```sql
SELECT 
    idempotency_key,
    COUNT(*) AS webhook_count,
    GROUP_CONCAT(id) AS webhook_ids
FROM payment_webhooks
GROUP BY idempotency_key
HAVING COUNT(*) > 1;
```

### 8. Order Conversion Rate
معدل تحويل الحجوزات إلى طلبات:
```sql
SELECT 
    (SELECT COUNT(*) FROM holds) AS total_holds,
    (SELECT COUNT(*) FROM orders) AS total_orders,
    ROUND((SELECT COUNT(*) FROM orders) * 100.0 / (SELECT COUNT(*) FROM holds), 2) AS conversion_rate_percentage;
```

---

## 🛠️ Maintenance Queries

### Clear Expired Holds
حذف الحجوزات المنتهية:
```sql
DELETE FROM holds 
WHERE status = 'active' 
  AND expires_at < NOW();
```

⚠️ **تحذير:** هذا الكود سيحذف البيانات بشكل دائم!

### Reset Test Data
إعادة تعيين البيانات التجريبية:
```sql
-- حذف جميع البيانات
DELETE FROM payment_webhooks;
DELETE FROM orders;
DELETE FROM holds;
DELETE FROM products;

-- إعادة تعيين auto_increment
ALTER TABLE payment_webhooks AUTO_INCREMENT = 1;
ALTER TABLE orders AUTO_INCREMENT = 1;
ALTER TABLE holds AUTO_INCREMENT = 1;
ALTER TABLE products AUTO_INCREMENT = 1;
```

⚠️ **تحذير:** هذا سيحذف جميع البيانات!

بعدها شغّل:
```bash
docker compose exec app php artisan db:seed
```

---

## 📈 Real-Time Monitoring

### Monitor Active Transactions
راقب العمليات الجارية:
```sql
-- في تبويب SQL، شغّل هذا الكود كل بضع ثواني
SELECT 
    p.name,
    p.stock,
    COUNT(DISTINCT h.id) AS active_holds,
    SUM(CASE WHEN h.status = 'active' AND h.expires_at > NOW() THEN h.quantity ELSE 0 END) AS held_quantity,
    COUNT(DISTINCT o.id) AS total_orders,
    SUM(CASE WHEN o.status = 'paid' THEN o.quantity ELSE 0 END) AS sold_quantity
FROM products p
LEFT JOIN holds h ON p.id = h.product_id
LEFT JOIN orders o ON p.id = o.product_id
GROUP BY p.id, p.name, p.stock;
```

---

## 🎨 Tips & Tricks

### 1. Export Data
لتصدير البيانات:
1. اختر الجدول
2. اضغط **Export**
3. اختر الصيغة (CSV, SQL, JSON)
4. اضغط **Go**

### 2. Import Data
لاستيراد البيانات:
1. اختر Database
2. اضغط **Import**
3. اختر الملف
4. اضغط **Go**

### 3. Search
للبحث في الجدول:
1. افتح الجدول
2. اضغط **Search**
3. أدخل معايير البحث
4. اضغط **Go**

### 4. Visual Query Builder
لبناء استعلامات بصرياً:
1. اختر الجدول
2. اضغط **Designer**
3. اسحب الجداول وأنشئ العلاقات

### 5. Bookmarks
لحفظ الاستعلامات المهمة:
1. شغّل الاستعلام
2. في الأسفل، أدخل اسم للـ Bookmark
3. اضغط **Bookmark this SQL query**

---

## 🔒 Security Notes

### Development Only
⚠️ **مهم:** phpMyAdmin هذا معد للتطوير فقط!

في Production:
- لا تستخدم root password بسيط
- لا تعرض phpMyAdmin للإنترنت
- استخدم VPN أو IP whitelisting
- فعّل 2FA إذا كان متاحاً

### Best Practices
✅ استخدم read-only user للتقارير  
✅ قم بعمل backup قبل أي عملية حذف  
✅ استخدم transactions للتعديلات الكبيرة  
✅ راقب slow queries في تبويب Status  

---

## 🐛 Troubleshooting

### Cannot Connect
```
Error: Cannot connect to MySQL server
```
**الحل:**
```bash
docker compose restart db phpmyadmin
```

### Wrong Password
```
Error: Access denied for user
```
**الحل:** تأكد من:
- Username: `root`
- Password: `root`
- Server: `db`

### Timeout
```
Error: Your session has expired
```
**الحل:** أعد تسجيل الدخول

---

## 📊 Dashboard Widgets

في الصفحة الرئيسية لـ flash_sale database، يمكنك رؤية:

- **Tables** - عدد الجداول
- **Size** - حجم قاعدة البيانات
- **Records** - عدد السجلات
- **Collation** - utf8mb4_unicode_ci

---

## 🎓 Learning Resources

### SQL Basics
```sql
-- SELECT
SELECT * FROM products WHERE stock > 10;

-- INSERT
INSERT INTO products (name, price, stock) VALUES ('Test', 100, 50);

-- UPDATE
UPDATE products SET stock = stock - 1 WHERE id = 1;

-- DELETE
DELETE FROM holds WHERE status = 'expired';

-- JOIN
SELECT o.*, p.name 
FROM orders o 
JOIN products p ON o.product_id = p.id;
```

### Indexes
لعرض الـ indexes:
```sql
SHOW INDEX FROM products;
SHOW INDEX FROM holds;
SHOW INDEX FROM orders;
```

### Performance
لتحليل الأداء:
```sql
EXPLAIN SELECT * FROM holds WHERE product_id = 1 AND status = 'active';
```

---

## ✨ Quick Access Links

بعد فتح phpMyAdmin:

1. **Structure** - هيكل الجدول
2. **Browse** - عرض البيانات
3. **SQL** - تشغيل استعلامات
4. **Search** - البحث
5. **Insert** - إضافة سجل جديد
6. **Export** - تصدير البيانات
7. **Import** - استيراد البيانات
8. **Operations** - عمليات على الجدول

---

**Happy Database Browsing! 🚀**
