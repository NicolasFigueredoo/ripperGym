# Ripper Gym · Panel + Agente Gym-Manager

Laravel 12 listo para Hostinger (rippergym.online). Incluye:
- Login propio (sin npm, sin build).
- Panel en `/panel`: adentro ahora, ingresos y rechazos, cobros del día (efectivo/electrónico), productos, horarios pico, vencimientos con botón de WhatsApp. Se refresca cada 30 s. Filtro por sede.
- API del agente: `POST /api/agente/ping` y `POST /api/agente/sync`.
- Comandos: `php artisan gym:usuario`, `php artisan gym:sede crear|token|listar`.

## Instalación en Hostinger (SSH)

```bash
cd ~/domains/rippergym.online
unzip rippergym.zip
cd rippergym
composer install --no-dev --optimize-autoloader
cp .env.example .env
nano .env                       # completar DB_DATABASE, DB_USERNAME, DB_PASSWORD
php artisan key:generate
php artisan migrate --force
php artisan gym:usuario tu@email.com "Nico"
php artisan gym:sede crear "Quilmes Centro"
php artisan gym:sede crear "Calchaqui"
php artisan gym:sede crear "Sede 3"
php artisan config:cache && php artisan route:cache && php artisan view:cache
chmod -R 775 storage bootstrap/cache

cd ~/domains/rippergym.online
mv public_html public_html_old
ln -s rippergym/public public_html
```

Si cambiás el `.env` después: `php artisan config:cache`.

## Agente en cada PC
Ver la carpeta `agente-windows` (zip aparte):
`config.ini` → `url=https://rippergym.online/api/agente` y el `token=` de esa sede.
Luego `probar.bat` y `instalar.bat` como administrador.
En Windows 7: actualización KB3140245 + `tls12-windows7.reg` + reiniciar.

## Datos
| Gym-Manager | Tabla | Frecuencia |
|---|---|---|
| ingresos | gm_ingresos | cada 30 s |
| cuotasocio | gm_cuotas | cada 30 s + últimos 3 días cada 10 min |
| ventas | gm_ventas | cada 30 s + últimos 3 días cada 10 min |
| personal (socios) | gm_socios | completa cada 10 min |
| articulos / actividades / lockers | gm_articulos / gm_actividades / gm_lockers | completas cada 10 min |

"Adentro" = ingreso aceptado en los últimos 90 min (`GYM_PERMANENCIA_MINUTOS`).
No se sincronizan las tablas con contraseñas de Gym-Manager (`permisousuario`, `visordesucesos`).
