#!/bin/bash

echo "🚀 Setting up Flash-Sale Checkout System..."
echo ""

# Check if Docker is installed
if ! command -v docker &> /dev/null; then
    echo "❌ Docker is not installed. Please install Docker first."
    exit 1
fi

# Check if Docker Compose is installed
if ! command -v docker-compose &> /dev/null; then
    echo "❌ Docker Compose is not installed. Please install Docker Compose first."
    exit 1
fi

echo "✅ Docker and Docker Compose found"
echo ""

# Build Docker images
echo "📦 Building Docker images..."
docker-compose build

echo ""
echo "🏗️  Starting containers..."
docker-compose up -d

echo ""
echo "⏳ Waiting for database to be ready..."
sleep 10

echo ""
echo "🔧 Setting up Laravel..."

# Copy environment file
docker-compose exec -T app cp .env.docker .env

# Generate application key
docker-compose exec -T app php artisan key:generate

# Run migrations
echo "📊 Running database migrations..."
docker-compose exec -T app php artisan migrate --force

# Seed database
echo "🌱 Seeding database..."
docker-compose exec -T app php artisan db:seed --force

# Set permissions
echo "🔐 Setting permissions..."
docker-compose exec -T app chown -R www-data:www-data /var/www/html/storage
docker-compose exec -T app chown -R www-data:www-data /var/www/html/bootstrap/cache

echo ""
echo "✅ Setup completed successfully!"
echo ""
echo "📍 Application is running at: http://localhost:8000"
echo "📍 MySQL is available at: localhost:3307"
echo "📍 Redis is available at: localhost:6380"
echo ""
echo "🧪 Run tests with: docker-compose exec app php artisan test"
echo "📊 View logs with: docker-compose logs -f app"
echo ""
echo "🎉 Happy coding!"
