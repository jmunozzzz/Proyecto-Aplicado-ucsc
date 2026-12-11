# Piloto de diagnóstico: Systeme.io + Make + Gemini

| Archivo | Qué es |
| --- | --- |
| `planilla-diagnosticos.xlsx` | Base de la planilla. Se sube a Drive y se abre como Google Sheets. |
| `gemini/prompt-sistema.md` | Prompt de metodología. Los `{{...}}` se llenan con la plantilla de metodología. También está en la hoja Config. |
| `gemini/cuerpo-peticion.json` | Cuerpo de la llamada HTTP a Gemini con su formato de salida fijo. |

Plantilla de metodología para la empresa: https://claude.ai/artifact/NTEAMeof65xRW5xbFJEGDa

## Estado de Systeme.io (verificado)

La cuenta ya tiene **API pública y webhooks activos**: App NM los usa (`app/Services/Systeme/SystemeClient.php`).
- API: `https://api.systeme.io`, cabecera `X-API-Key`. Se pueden crear hasta 3 claves: crear **una nueva solo para Make**, no reutilizar la de App NM.
- Disponible: buscar/crear/actualizar contactos (`/api/contacts`), crear etiquetas (`/api/tags`) y asignarlas (`/api/contacts/{id}/tags`).
- Webhooks: máximo 10 por cuenta; revisar cuántos ocupa ya App NM.
- Make tiene conector nativo de Systeme.io; si le falta alguna acción, usar el módulo HTTP con la API.

## Escenario de Make

1. **Webhook** — recibe el envío del formulario (Tally).
2. **Sheets: Add a row** en `Respuestas` — respuestas tal cual + `json_original`.
3. **Sheets: Get range** `Config`, `Preguntas` y `Niveles`.
4. **Cálculo** (Set variables) — puntaje por dimensión 0–100, total ponderado, nivel y alertas. Sin IA.
5. **JSON: Create JSON** — arma `cuerpo-peticion.json` (evita que comillas o saltos de línea rompan la petición).
6. **HTTP: Make a request** a Gemini:
   - `POST https://generativelanguage.googleapis.com/v1beta/models/{modelo}:generateContent`
   - Cabecera `x-goog-api-key` (guardada como conexión o variable de Make, no escrita en el módulo).
7. **JSON: Parse JSON** sobre `candidates[0].content.parts[0].text`. Guardar también `usageMetadata.promptTokenCount` y `candidatesTokenCount`.
8. **Sheets: Add a row** en `Diagnosticos` con `version_prompt` y `modelo` de Config; `estado` = `en_revision` si `revision_manual` = Sí, si no `generado`.
9. **Google Docs: Create from template** → PDF en Drive → `url_informe_pdf`.
10. **Systeme** — buscar/crear contacto por correo, asignar la etiqueta del nivel (hoja Niveles) y guardar el enlace del informe en un campo del contacto. La etiqueta activa la secuencia de correos en Systeme.

**Manejo de errores** en los pasos 6, 7 y 10: fila en `Errores` + correo de aviso. La respuesta original ya quedó guardada en el paso 2, así que nada se pierde.

Durante el piloto, los pasos 9 y 10 se ejecutan cuando alguien cambia `estado` a `aprobado` (segundo escenario que vigila esa columna).

## Seguridad

- Gemini con **facturación activada** (plan pagado): en el nivel gratuito Google puede usar los datos.
- A Gemini solo van el `id_respuesta`, los puntajes y las respuestas abiertas: nunca nombre ni correo.
- Cuentas de Make, Google y Gemini a nombre de la empresa. Exportar el blueprint del escenario y guardarlo aquí al terminar.

## Pendiente de la empresa

- [ ] Completar la plantilla de metodología.
- [ ] Cuenta de correo de la empresa para Make, Google y Gemini.
- [ ] Clave de API de Gemini con facturación activada.
