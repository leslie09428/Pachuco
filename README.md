# PachucoIA en PHP

Versión independiente en PHP nativo del sitio PachucoIA. La aplicación original de Next.js permanece intacta. Las páginas, el chat y la generación de voz corren con PHP; JavaScript en el navegador conserva los controles interactivos, el micrófono y el personaje 3D.

## Requisitos

- PHP 8.1 o posterior.
- Extensiones PHP `curl`, `json`, `mbstring`, `openssl` y `session`.
- Una clave de OpenAI para el chat y la generación de voz.
- Para cuentas: URL y clave anon/public de un proyecto Supabase configurado para registro por correo.

## Ejecutar localmente

Desde la raíz del repositorio, crea o actualiza el archivo `.env` con `OPENAI_API_KEY`. El modelo del chat se puede configurar con `OPENAI_CHAT_MODEL` (por defecto, `gpt-4o-mini`); la voz usa `OPENAI_TTS_MODEL` (por defecto, `gpt-4o-mini-tts`) y `OPENAI_TTS_VOICE` (por defecto, `onyx`). No publiques ni subas ese archivo al repositorio.

En Windows con XAMPP, abre PowerShell desde la raíz del repositorio y ejecuta:

```powershell
& 'C:\xampp\php\php.exe' -S 127.0.0.1:8000 -t php php/router.php
```

Abre <http://127.0.0.1:8000>. Las rutas disponibles son `/`, `/historia`, `/calo`, `/vestimenta` y `/costumbres`.

La imagen del fondo está incluida en `assets/plaza-pachuco.png`. El modelo pachuco ocupa aproximadamente 597 MB y se carga en el navegador; la primera carga puede tardar. Si copias únicamente el contenido de `php/` a XAMPP, crea `models/` junto a `index.php` y copia ahí `pachuco.glb` desde `public/models/`. Por ejemplo, la ruta debe quedar como `C:\xampp\htdocs\cronicas-del-pachuco\models\pachuco.glb`. Si conservas la estructura completa del repositorio, también se sirve desde `public/models/`.

## Apache

Configura `php/` como raíz pública del sitio y activa `mod_rewrite` y `AllowOverride All`. El archivo `.htaccess` enruta las páginas y APIs al controlador PHP. La aplicación detecta automáticamente si está instalada en la raíz del dominio o en una subcarpeta, por ejemplo `/cronicas-del-pachuco/`. Mantén las claves en variables de entorno o en `.env` fuera de la raíz pública.

## Servicios

- `/api/chat`: consulta a OpenAI y entrega respuestas con el contexto cultural local.
- `/api/voice`: genera audio MP3 con OpenAI TTS, usando `OPENAI_TTS_MODEL` y `OPENAI_TTS_VOICE`; si falla, el navegador usa `speechSynthesis` como respaldo.

El reconocimiento del micrófono y la interacción WebGL dependen de capacidades del navegador; la clave de OpenAI permanece en el servidor.
