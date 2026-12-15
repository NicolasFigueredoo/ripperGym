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

## Molinete en vivo, pases sin llavero, pagos y sucesos (dic 2026)
Después de subir: `php artisan migrate --force` (crea la tabla `sucesos`) y `php artisan route:cache && php artisan view:cache`.

- **Pantalla del molinete**: `/panel/molinete?sede=ID` (otra pestaña o segundo monitor). En Recepción y en el panel admin aparece además una cajita abajo a la derecha con cada pasada (se puede ocultar).
  Las pasadas salen de `gm_ingresos`: llegan tan rápido como el agente sincronice `ingresos`. **Para verlas casi al instante, bajar ese intervalo del agente de 30 s a 3–5 s.**
- **Historial de pagos**: en la ficha del socio (Recepción). Muestra todo lo que hay en `gm_cuotas`/`gm_ventas` para ese DNI, de todas las sedes. Si faltan pagos viejos, el agente tiene que mandar una vez `cuotasocio` completa (incremental desde Id 0).
- **Hacer pasar (sin llavero)**: botón en la ficha del socio. Encola un cambio `tipo=puerta` con `accion=pase` y `dni`, `apellido`, `nombre`, `tarjeta`, `actividad`, `descontar` (1/0), `por_clases`, `usuario`.
  Un agente viejo solo abre la puerta. **El agente nuevo debe además**: registrar el ingreso en la tabla `ingresos` de Gym-Manager y, si `descontar=1` y `por_clases=1`, restar 1 a `xclase` en `personal`; y devolver en el resultado `{"id":..,"ok":true,"clases":<lo que quedó>}`.
- **Sucesos** (solo admin): `/panel/sucesos`. Registra ingresos al sistema (y fallidos), altas/cambios/bajas de socios con el antes→después, fotos, cobros, ventas, anulaciones, aperturas de puerta, pases, configuración de actividades y categorías, y los cambios de precio que se hagan en Gym-Manager (se detectan al sincronizar artículos/actividades). Se puede filtrar y bajar a Excel (CSV).

## Pistola de código de barras (dic 2026)
Después de subir: `php artisan migrate --force` (crea `gm_articulo_barras`) y `php artisan route:cache && php artisan view:cache`.

- Los códigos salen de `articulos.codigobarras` de Gym-Manager (en el panel: `gm_articulos.codigo`). Los artículos sin código aparecen como `SIN-COD-...` y en Vender dicen "sin código de barras".
- En Recepción, en cualquier pestaña, la pistola (que escribe como teclado y termina con Enter) agrega el producto: en **Vender** va directo al carrito; en **Socios** o **Caja** abre la ventana "Venta rápida" con el total y el botón Cobrar. Es el mismo carrito.
- Si el código no está cargado, se elige el producto en la ventana que aparece y queda guardado en `gm_articulo_barras` (por nombre, vale para todas las sedes). Queda en Sucesos. No se escribe en Gym-Manager.
- No se toman como producto los escaneos hechos en el campo del llavero ni en el buscador de socios. Un código de 10 números que no es de ningún producto se trata como llavero.
