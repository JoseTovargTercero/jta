# PRODUCT

**Qué es.** Tienda pública de **JTA — Jinaijtati**, montada sobre la plataforma iSeller (PHP + MySQL, XAMPP). Vende textiles y productos de la marca; el marketplace raíz lista las tiendas disponibles.

**Quién compra.** Comprador venezolano que entra desde el móvil, en buena parte por redes o enlace directo de la tienda, con datos móviles lentos y sin cuenta creada.

**Qué tiene que lograr la superficie.**
- Entender de quién es la tienda en menos de dos segundos: marca, no plataforma.
- Encontrar un producto y agregarlo al carrito sin fricción.
- Completar el checkout (modo Operate) sin dudas sobre precios en $ y Bs.
- Registrarse solo cuando haga falta; el chat y el delivery son el soporte real.

**Superficies públicas.** Portada de tienda (`/jta`), marketplace (`/`), producto (modal), carrito, checkout, perfil, chat, login, registro, recuperación de contraseña, mantenimiento.

**Verdad de producto que no se toca.** Precios, stock, categorías, textos legales y nombres de producto salen de la base de datos. La marca cambia la apariencia, no los datos.

**Supuestos (declarados, no verificados).** Esta instalación es de una sola marca: todo lo público se viste con JTA aunque el motor sea multi-tienda. Si mañana entran tiendas de terceros, la capa de marca debe condicionarse a `es_tienda_individual`.

**Restricciones.** Sin build step: CSS plano y `@font-face` servidos desde `iseller_store/assets`. No se agregan dependencias. La base de datos no se modifica para cambiar el diseño.
