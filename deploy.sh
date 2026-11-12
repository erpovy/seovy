#!/bin/bash
# Seovy production deploy. Usage (on the server, as the deploy user):
#   bash deploy.sh
# Optional: PHP_FPM_SERVICE=php8.2-fpm bash deploy.sh   -> also reloads PHP-FPM (opcache) via sudo
set -euo pipefail

cd "$(dirname "$0")"

echo "=== Seovy Production Deployment Starting ==="

# 0. Ön kontroller: crawler (SafeHttpClient) curl eklentisi olmadan çalışmaz
if ! php -m | grep -qi '^curl$'; then
    echo "HATA: PHP curl eklentisi yüklü değil (php -m). Deploy durduruldu." >&2
    exit 1
fi

# 1. Bakım modunu aç; hangi adımda hata olursa olsun site tekrar açılır
php artisan down || true
trap 'echo "!!! Deploy başarısız, bakım modu kapatılıyor."; php artisan up' ERR

# 2. En son kodları çek (yerel değişiklik varsa birleştirme yerine dur)
git pull --ff-only origin master

# 3. PHP bağımlılıkları
composer install --no-dev --optimize-autoloader --no-interaction

# 4. Veritabanı migration'ları (otomatik onaylı)
php artisan migrate --force

# 5. Önbellekleri temizle ve yeniden oluştur
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache

# 6. Ön yüz varlıkları repoda derlenmiş geliyor (public/build); sunucuda npm build yapılmaz,
#    yoksa izlenen dosyalar değişir ve sonraki git pull çakışır.

# 7. Queue worker'lar eski kodu bellekte tutar: yeniden başlat
php artisan queue:restart

# 8. İsteğe bağlı: opcache için PHP-FPM reload
if [ -n "${PHP_FPM_SERVICE:-}" ]; then
    sudo systemctl reload "$PHP_FPM_SERVICE"
fi

# 9. Bakım modunu kapat
trap - ERR
php artisan up

echo "=== Seovy Production Deployment Completed Successfully! ==="
