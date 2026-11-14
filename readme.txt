=== Cookiemator ===
Contributors: ramgonzalvez
Tags: cookies, gdpr, rgpd, consent, privacy
Requires at least: 5.8
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Gestión avanzada de consentimiento de cookies RGPD/AEPD de 2 capas 100% gratuita con bloqueo preventivo, Consent Mode v2, escáner y auditoría.

== Description ==

**Cookiemator** es una solución ligera, completa, autoalojada y **100% gratuita** diseñada para cumplir con el RGPD europeo (GDPR), la directiva ePrivacy y las directrices sobre cookies de la AEPD española en WordPress, sin depender de suscripciones mensuales externas ni versiones de pago.

A diferencia de otras soluciones que limitan funciones esenciales o cobran por número de visitas, Cookiemator ofrece todas sus herramientas avanzadas desbloqueadas desde el primer momento, manteniendo los datos en tu propio servidor y cuidando el rendimiento de tu web.

= Características principales =

* **100% Gratuito y Sin Límites (Sin versión Pro ni suscripciones):** Todas las funciones están incluidas sin coste, sin límites de páginas vistas mensuales, sin marcas de agua obligatorias y sin conectar tu web a paneles de control externos de pago.
* **Cumplimiento en dos capas (Directrices de la AEPD y RGPD):** Banner inicial de primera capa con botones de «Aceptar todas» y «Rechazar todas» de idéntico tamaño, color y relevancia visual (cero patrones oscuros), más un botón de «Ajustes» en tercera posición.
* **Modal de preferencias multipestaña (Segunda capa):** Ventana emergente con pestañas de Consentimiento, Detalles y Acerca de las cookies, interruptores granulares por categoría (Necesarias, Preferencias, Estadísticas, Marketing) y botón de cierre (X) en la esquina superior derecha.
* **Bloqueo preventivo de scripts e iframes:** Intercepta automáticamente los scripts no esenciales (analítica, píxeles publicitarios, mapas de calor) y los iframes externos (YouTube, Vimeo, Google Maps) hasta que el visitante otorga su consentimiento explícito.
* **Google Consent Mode v2 nativo:** Emite las señales por defecto y actualizadas (`ad_storage`, `ad_user_data`, `ad_personalization`, `analytics_storage` y `personalization_storage`) directamente en el `<head>`.
* **Catálogo híbrido de cookies (Escáner automático WP-Cron + Editor manual):** Escanea periódicamente el HTML de tu sitio y las cookies activas mediante WP-Cron (diaria, semanal o mensualmente), permitiéndote además añadir, editar o eliminar cookies de forma manual.
* **Registro de auditoría RGPD en base de datos:** Registra cada consentimiento del usuario en tu propia base de datos con un UUID único y dirección IP anonimizada, listo para exportar en formato CSV ante cualquier inspección o requerimiento legal.
* **Optimizado para WPO y Core Web Vitals:** Código limpio, ultraligero y sin dependencias externas pesadas para no penalizar la velocidad de carga ni provocar saltos de diseño (CLS).
* **Diseño, colores y textos 100% personalizables:** Adapta los colores de botones, fondos, bordes, radios de esquina, tipografías (heredando la de tu tema o usando Google Fonts), logotipo y cada texto del banner y del modal.
* **Shortcodes integrados:** Utiliza `[rgcookies_link]` para reabrir el modal de preferencias desde cualquier lugar y `[rgcookies_declaration]` para mostrar la tabla categorizada de declaración de cookies en tu página de Política de Cookies.

= Servicios externos =

Este plugin no envía ningún dato a servidores externos por sí mismo. Sin embargo, permite al administrador del sitio configurar opcionalmente la carga condicional (estrictamente después del consentimiento del usuario) de los siguientes servicios de terceros:

* **Google Fonts:** Si el administrador selecciona una fuente de Google (Inter, Poppins, Roboto, Montserrat) en lugar de heredar la fuente del tema, la hoja de estilos se carga desde `https://fonts.googleapis.com` ([Política de privacidad de Google](https://policies.google.com/privacy?hl=es)).
* **Google Analytics 4 / Google Tag Manager / Google Ads:** Si el administrador configura sus ID de seguimiento en los ajustes del plugin, los scripts se conectan a `https://www.googletagmanager.com` únicamente después de que el visitante acepte la categoría correspondiente ([Política de privacidad de Google](https://policies.google.com/privacy?hl=es)).
* **Meta Pixel (Facebook):** Si se configura un ID de píxel, se conecta a `https://connect.facebook.net` tras otorgarse el consentimiento de Marketing ([Política de privacidad de Meta](https://www.facebook.com/about/privacy/)).
* **TikTok Pixel:** Si se configura un ID de píxel, se conecta a `https://analytics.tiktok.com` tras otorgarse el consentimiento de Marketing ([Política de privacidad de TikTok](https://www.tiktok.com/legal/page/eea/privacy-policy/es)).
* **LinkedIn Insight Tag:** Si se configura un Partner ID, se conecta a `https://snap.licdn.com` tras otorgarse el consentimiento de Marketing ([Política de privacidad de LinkedIn](https://es.linkedin.com/legal/privacy-policy)).
* **Microsoft Clarity:** Si se configura un ID de proyecto, se conecta a `https://www.clarity.ms` tras otorgarse el consentimiento de Analítica ([Declaración de privacidad de Microsoft](https://privacy.microsoft.com/es-es/privacystatement)).
* **Hotjar:** Si se configura un ID de sitio, se conecta a `https://static.hotjar.com` tras otorgarse el consentimiento de Analítica ([Política de privacidad de Hotjar](https://www.hotjar.com/legal/policies/privacy/)).

== Installation ==

1. Sube la carpeta `cookiemator` al directorio `/wp-content/plugins/` o instálalo directamente a través de la pantalla de plugins de WordPress.
2. Activa el plugin desde el menú «Plugins» en WordPress.
3. Ve al menú **Cookiemator** en tu panel de administración de WordPress para personalizar colores, logotipos, textos y ejecutar el escáner de cookies.

== Frequently Asked Questions ==

= ¿Es realmente 100% gratuito o tiene funciones bloqueadas de pago? =
Es completamente gratuito. No existe versión Pro, ni pagos ocultos, ni suscripciones mensuales, ni límites por volumen de visitas o páginas vistas. Todas las funcionalidades avanzadas (Google Consent Mode v2, bloqueo automático de scripts e iframes, escáner híbrido WP-Cron y registro de auditoría exportable a CSV) están incluidas y desbloqueadas para todos los usuarios.

= ¿Cumple con las directrices actuales de la AEPD y el RGPD europeo? =
Sí. Cookiemator ha sido diseñado siguiendo los criterios técnicos de la Agencia Española de Protección de Datos (AEPD) y el RGPD: botones de «Aceptar todas» y «Rechazar todas» en la primera capa con idéntica prominencia visual, bloqueo preventivo real antes del consentimiento, selección granular por categorías y registro de pruebas de consentimiento.

= ¿Necesito crear una cuenta en algún servicio externo o pagar una cuota mensual? =
No. El plugin es 100% autónomo (self-hosted). Todo el procesamiento, el catálogo de cookies y el registro de auditoría se guardan directamente en tu propia instalación de WordPress, sin depender de plataformas externas ni compartir datos de tus visitantes con terceros.

= ¿Cómo funciona la integración con Google Consent Mode v2? =
El plugin integra de forma nativa los parámetros oficiales de Google Consent Mode v2 (`ad_storage`, `ad_user_data`, `ad_personalization`, `analytics_storage` y `personalization_storage`). Envía el estado denegado por defecto antes de cargar las etiquetas y lo actualiza dinámicamente en cuanto el usuario acepta sus preferencias, sin necesidad de configuraciones complejas.

= ¿Ralentiza la velocidad de carga de la web (WPO)? =
No. El código del frontend está optimizado para consumir el mínimo de recursos, evitando librerías pesadas. Además, puedes elegir heredar la tipografía de tu propio tema para no realizar peticiones externas adicionales.

= ¿Cómo añado un enlace para reabrir el panel de configuración de cookies en el pie de página o en la página de Política de Cookies? =
Puedes insertar el shortcode `[rgcookies_link text="Configurar cookies"]` o añadir un enlace personalizado en cualquier menú de WordPress apuntando a `#cambiar-cookies`.

= ¿Cómo muestro la tabla categorizada de declaración de cookies en mi página de Política de Cookies? =
Inserta el shortcode `[rgcookies_declaration]` dentro del contenido de tu página de Política de Cookies. La tabla se actualizará automáticamente con las cookies activas de tu catálogo.

== Screenshots ==

1. Panel de ajustes de administración para la personalización de diseño, logotipo, colores, bordes y tipografía.
2. Catálogo híbrido de cookies con escáner periódico automático, editor de tabla manual y vista previa agrupada.
3. Registro de auditoría de consentimiento RGPD en base de datos con exportación directa a CSV.
4. Modal de preferencias de cookies multipestaña con selección granular por categorías y botones simétricos.

== Changelog ==

= 1.1.0 =
* Mejora de accesibilidad (WCAG) y SEO para Google PageSpeed Insights: reemplazadas las etiquetas `<h4>` del título del banner y del modal por contenedores semánticos neutros `<div>` para evitar saltos en la jerarquía de encabezados de la página.
* Ajustado el estilo del enlace directo «Ajustes» en el listado de plugins de WordPress.

= 1.0.9 =
* Añadido acceso directo «Ajustes» en el listado de plugins de WordPress con el estilo nativo del escritorio.

= 1.0.8 =
* Nuevos iconos vectoriales integrados en el panel de administración (menú lateral y cabecera), capturas de pantalla oficiales y documentación completa en español.

= 1.0.7 =
* Ajustes de interfaz y recursos gráficos.

= 1.0.6 =
* Mejoras de estabilidad y optimización general del escáner y del registro de auditoría.

= 1.0.2 =
* Actualizado el nombre y el slug del plugin para su envío a WordPress.org.
* Encolado de estilos y scripts y mejora en la gestión de peticiones y scripts personalizados.
* Corregida la etiqueta del menú de administración y la navegación por pestañas.

= 1.0.0 =
* Lanzamiento inicial.