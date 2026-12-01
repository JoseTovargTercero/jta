# DESIGN

Sistema de la tienda pública JTA. Fuente de verdad: `marca/` (brandboard, logotipos, tipografías) y la referencia visual entregada por el cliente. Implementación: `iseller_store/assets/css/jta-brand.css`, cargada después de `global-styles.css`.

## Paleta

| Token | Hex | Uso |
|---|---|---|
| `--jta-red` | `#A30A12` | Acción, precio, palabra de marca, segunda línea del titular |
| `--jta-red-deep` | `#7B070D` | Hover/pressed |
| `--jta-gold` | `#C79838` | Barra superior, botón de carrito, filetes, isotipo |
| `--jta-gold-soft` | `#E4C57F` | Hover del botón dorado, texto sobre rojo |
| `--jta-cream` | `#FAF6ED` | Fondo de página |
| `--jta-cream-deep` | `#F2EADB` | Superficies hundidas, pie |
| `--jta-ink` | `#241A15` | Texto principal |
| `--jta-ink-soft` | `#6A5A4C` | Texto secundario |
| `--jta-line` | `#E7DFD2` | Bordes de 1px |

El verde queda solo como estado semántico (`#3C6E52`). El dorado no es color de texto corrido: no alcanza contraste sobre crema.

## Tipografía

- **Klyra**: solo la palabra «JTA» del logotipo. Un peso real (400); nunca sintetizar negrita.
- **Poppins** Medium 500 / Bold 700: interfaz, titulares, precios, botones.
- Titular de portada: Poppins 700, `clamp(2rem, 4.6vw, 3.5rem)`, segunda línea en rojo.
- Cuerpo 15.5px / 1.6, medida 65–75 caracteres.

## Estructura de la portada

1. **Cabecera pegajosa**: logotipo (JTA sin tagline), navegación en píldoras (Inicio activo en rojo) con la nota «Envíos a todo el país», buscador en píldora, acciones.
2. **Héroe**: fondo crema con la retícula dorada desvanecida en los bordes; a la izquierda antetítulo `JTA · JINAJTJATI`, titular a dos tonos, subtítulo y CTA rojo en píldora; a la derecha la fotografía de etiquetas en marco redondeado.
3. **Categorías**: seis fichas blancas con icono dorado y etiqueta, centradas.
4. **Filtros**: dos selects en píldora, alineados a la grilla.
5. **Productos Destacados**: título partido en dos tonos, filetes dorados a los lados, «Ver todos» en píldora.
6. **Barra de confianza**: cuatro beneficios con icono, separados por filetes.
7. **Pie**: crema profundo.

## Componentes

- **Tarjeta de producto**: imagen sobre crema, título Poppins 700, precio en rojo abajo a la izquierda y botón dorado de 42px abajo a la derecha. La cantidad se ajusta en la ficha del producto.
- **Botón primario**: rojo sólido, radio 8px; `scale(.97)` al presionar.
- **Cabecera**: `position: sticky`, sin offsets manuales en el resto de páginas.
- **Estados del navegador**: selección dorada, foco rojo de 2px, scroll dorado sobre crema.

## Movimiento

Un solo gesto: la entrada del héroe (`jta-rise`, 700ms, ease-out exponencial). Nada más entra animado. `prefers-reduced-motion` desactiva duración y desplazamientos.

## Reglas

- La marca manda: nada de verdes de iSeller ni grises fríos en superficies públicas.
- Sin degradados de texto, sin halos de color, sin sombras duras.
- En pantalla angosta: navegación oculta, solo buscar, cuenta y carrito; categorías en 3 o 2 columnas; héroe en una columna.

## Panel de administración (`publico/production`)

El panel interno usa un tema propio inspirado en **DropX Admin** y se implementa en `publico/build/css/jta-pos.css` (se carga después del tema base y antes de los estilos de cada página).

- **Tipografía**: Geist (archivos en `publico/build/fonts/jta/`).
- **Paleta**: fondo `#f9fafb`, superficie `#ffffff`, borde `#e5e7eb`, texto `#111827`, secundario `#6b7280`, acento `#6366f1`.
- **Semánticos**: éxito `#10b981`, aviso `#f59e0b`, peligro `#ef4444`, info `#3b82f6`.
- **Tarjetas**: radio 12px, borde de 1px y sombra `0 1px 3px rgba(0,0,0,.05)`.
- **Controles**: radio 8px, altura mínima 36px, foco con anillo indigo.
- **Menú lateral**: 252px fijo en escritorio, blanco, sección en mayúsculas de 10.5px y elemento activo indigo; las secciones se abren como desplegables (acordeón, una a la vez) y la sección de la página actual arranca abierta. En móvil entra como capa.
- Los tokens `--jta-*` y `--dash-*` se remapean al tema claro dentro del panel; la tienda pública conserva la paleta JTA.
