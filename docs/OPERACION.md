# Manual de operación y recuperación

## Comandos

| Comando | Para qué |
|---|---|
| `php artisan restaurante:instalar` | Instalación nueva |
| `php artisan restaurante:actualizar [--estado]` | Aplicar o ver actualizaciones de esquema |
| `php artisan restaurante:respaldar [--llave]` | Respaldo inmediato (+ copia externa, + llave cifrada) |
| `php artisan restaurante:descifrar <origen.enc> <destino>` | Descifrar una copia externa |
| `php artisan restaurante:depurar` | Aplicar la retención de bitácora y sesiones |
| `php artisan restaurante:contrasena <correo>` | Asignar contraseña a un empleado y cerrar sus sesiones |
| `php artisan restaurante:pruebas-mysql` | Kit de pruebas sobre una copia aparte de la base |
| `php artisan restaurante:historial [--dias=365]` | Historial de ventas ficticio para pruebas (solo desarrollo, base sin pedidos) |

## Revisión semanal (5 minutos)

1. **Control → Respaldos**: hay respaldos automáticos de los últimos días y **Verificar** da «Íntegro».
2. La carpeta de copia externa tiene archivos recientes.
3. `storage/logs/laravel-AAAA-MM-DD.log` no muestra errores `CRITICAL` ni `ERROR` repetidos.
4. Espacio libre en disco del servidor y de la carpeta de respaldos.

## Recuperación

### A. Se borraron o dañaron datos (el servidor funciona)

1. **Control → Respaldos** → elija el respaldo anterior al problema → **Restaurar**.
2. Confirme con la contraseña de administrador. Antes de restaurar se guarda un respaldo del estado actual (por si hay que volver atrás).
3. Durante la restauración los demás usuarios ven una pantalla de mantenimiento.
4. Si el respaldo era de una versión anterior, las actualizaciones de esquema se aplican solas.

Lo que se registró entre la hora del respaldo y la restauración se pierde: anote las ventas de ese intervalo.

### B. El servidor se perdió

1. Prepare un equipo nuevo según `docs/DESPLIEGUE.md` hasta `composer install`.
2. Recupere de la copia externa el último respaldo y la llave:

   ```bash
   php artisan restaurante:descifrar respaldo_AAAAMMDD.sql.enc respaldo.sql
   php artisan restaurante:descifrar llave_cifrado_cedulas.enc llave.txt
   ```

3. Cree la estructura vacía con `php artisan restaurante:instalar ... --conservar-demo`.
4. Reponga la llave original (sin ella las cédulas de clientes quedan ilegibles). `llave.txt` contiene la llave en hexadecimal:

   ```bash
   mysql -u root -p -e "UPDATE RestauranteDB_seguridad.LLAVE_CIFRADO SET llave = UNHEX('<contenido de llave.txt>') WHERE id_llave = 1;"
   mysql -u root -p RestauranteDB < respaldo.sql
   php artisan restaurante:actualizar
   ```

5. Asigne contraseñas de nuevo si hace falta (`restaurante:contrasena`) y revise **Control → Empresa**.

### C. Nadie puede iniciar sesión como administrador

```bash
php artisan restaurante:contrasena correo-del-admin@restaurante.com
```

### D. «Sitio en mantenimiento» que no desaparece

Una restauración se interrumpió. Ejecute `php artisan cache:clear` (borra la marca de restauración en curso) y `php artisan up`.

## Datos personales (Ley 8968)

- **Acceso:** Clientes → ícono de descarga: exporta en JSON los datos y compras de un cliente.
- **Supresión:** Clientes → Anonimizar: borra nombre, teléfono, correo y cédula y conserva las facturas (obligación tributaria).
- **Retención:** la bitácora se borra pasados los días configurados en **Control → Empresa** (por defecto 365).
- Cada exportación y anonimización queda en la bitácora.
