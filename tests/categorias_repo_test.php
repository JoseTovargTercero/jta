<?php
/**
 * Pruebas de configurar/categorias_repo.php (integración sobre la base de pruebas).
 */

require_once JTA_ROOT . '/configurar/categorias_repo.php';

/**
 * Limpia las tablas del dominio y siembra el negocio 1.
 */
function categorias_prueba_preparar(): mysqli
{
    test_reset('negocio', 'sucursales', 'categorias_producto', 'productos', 'stock');
    test_seed_negocio(1);

    return test_db();
}

/**
 * Siembra una categoría directamente con SQL preparado.
 */
function categorias_prueba_sembrar(
    mysqli $db,
    int $bssId,
    string $nombre,
    string $slug,
    ?int $padreId = null,
    ?string $grupo = null,
    int $orden = 0,
    int $activo = 1
): int {
    $stmt = $db->prepare(
        'INSERT INTO `categorias_producto`
            (`bss_id`, `padre_id`, `nombre`, `slug`, `grupo`, `orden`, `activo`)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->bind_param('iisssii', $bssId, $padreId, $nombre, $slug, $grupo, $orden, $activo);
    $stmt->execute();
    $id = (int) $db->insert_id;
    $stmt->close();

    return $id;
}

/**
 * Asocia un producto a una categoría.
 */
function categorias_prueba_producto(mysqli $db, int $bssId, int $categoriaId, string $nombre): int
{
    $stmt = $db->prepare(
        'INSERT INTO `productos` (`nombre`, `categoria`, `bss_id`) VALUES (?, ?, ?)'
    );
    $stmt->bind_param('sii', $nombre, $categoriaId, $bssId);
    $stmt->execute();
    $id = (int) $db->insert_id;
    $stmt->close();

    return $id;
}

test('categorias: crear genera el slug a partir del nombre y quita acentos', function (): void {
    $db = categorias_prueba_preparar();

    $id = categorias_crear($db, 1, ['nombre' => '  Camisetas Niño  ']);
    assert_true($id > 0);

    $categoria = categorias_obtener($db, 1, $id);
    assert_not_null($categoria);
    assert_same('Camisetas Niño', $categoria['nombre']);
    assert_same('camisetas-nino', $categoria['slug']);
    assert_null($categoria['padre_id']);
    assert_null($categoria['grupo']);
    assert_same(0, $categoria['orden']);
    assert_same(1, $categoria['activo']);
    assert_same(0, $categoria['producto_count']);
    assert_null($categoria['padre_nombre']);

    $vacio = assert_throws(fn() => categorias_crear($db, 1, ['nombre' => '   ']), RuntimeException::class);
    assert_contains('obligatorio', $vacio->getMessage());

    $largo = assert_throws(
        fn() => categorias_crear($db, 1, ['nombre' => str_repeat('a', 151)]),
        RuntimeException::class
    );
    assert_contains('150', $largo->getMessage());

    $duplicado = assert_throws(
        fn() => categorias_crear($db, 1, ['nombre' => 'Camisetas Niño']),
        RuntimeException::class
    );
    assert_contains('Ya existe', $duplicado->getMessage());
});

test('categorias: un slug repetido en el negocio recibe sufijo -2, -3', function (): void {
    $db = categorias_prueba_preparar();

    $uno = categorias_crear($db, 1, ['nombre' => 'Camisas', 'slug' => 'Ropa']);
    $dos = categorias_crear($db, 1, ['nombre' => 'Pantalones', 'slug' => 'ropa']);
    $tres = categorias_crear($db, 1, ['nombre' => 'Zapatos', 'slug' => 'ropa']);

    assert_same('ropa', categorias_obtener($db, 1, $uno)['slug']);
    assert_same('ropa-2', categorias_obtener($db, 1, $dos)['slug']);
    assert_same('ropa-3', categorias_obtener($db, 1, $tres)['slug']);
});

test('categorias: el slug explícito también se normaliza', function (): void {
    $db = categorias_prueba_preparar();

    $id = categorias_crear($db, 1, [
        'nombre' => 'Accesorios',
        'slug' => '  Ropa / Niño & Bebé  ',
    ]);

    assert_same('ropa-nino-bebe', categorias_obtener($db, 1, $id)['slug']);
});

test('categorias: listar ordena por orden y nombre, con producto_count y padre_nombre', function (): void {
    $db = categorias_prueba_preparar();

    $abrigos = categorias_prueba_sembrar($db, 1, 'Abrigos', 'abrigos', null, 'Invierno', 1);
    $bufandas = categorias_prueba_sembrar($db, 1, 'Bufandas', 'bufandas', null, 'Invierno', 1);
    $bebes = categorias_prueba_sembrar($db, 1, 'Bebés', 'bebes', null, null, 2);
    $hijo = categorias_prueba_sembrar($db, 1, 'Abrigos de niño', 'abrigos-de-nino', $abrigos, 'Invierno', 9);

    categorias_prueba_producto($db, 1, $abrigos, 'Abrigo largo');
    categorias_prueba_producto($db, 1, $abrigos, 'Abrigo corto');
    categorias_prueba_producto($db, 1, $bebes, 'Body');

    $filas = categorias_listar($db, 1);
    assert_count(4, $filas);

    $nombres = array_column($filas, 'nombre');
    assert_same(['Abrigos', 'Bufandas', 'Bebés', 'Abrigos de niño'], $nombres);

    assert_same(2, $filas[0]['producto_count']);
    assert_same(0, $filas[1]['producto_count']);
    assert_same(1, $filas[2]['producto_count']);
    assert_null($filas[0]['padre_nombre']);
    assert_same('Abrigos', $filas[3]['padre_nombre']);
    assert_same($abrigos, $filas[3]['padre_id']);
    assert_same($hijo, $filas[3]['id']);
    assert_same($bufandas, $filas[1]['id']);
});

test('categorias: el árbol anida dos y tres niveles respetando el orden', function (): void {
    $db = categorias_prueba_preparar();

    $ropa = categorias_prueba_sembrar($db, 1, 'Ropa', 'ropa', null, null, 1);
    $camisas = categorias_prueba_sembrar($db, 1, 'Camisas', 'camisas', $ropa, null, 2);
    $mangaLarga = categorias_prueba_sembrar($db, 1, 'Camisas manga larga', 'camisas-manga-larga', $camisas, null, 3);
    $pantalones = categorias_prueba_sembrar($db, 1, 'Pantalones', 'pantalones', $ropa, null, 4);
    $calzado = categorias_prueba_sembrar($db, 1, 'Calzado', 'calzado', null, null, 5);

    $arbol = categorias_arbol($db, 1);
    assert_count(2, $arbol);

    assert_same($ropa, $arbol[0]['id']);
    assert_same('Ropa', $arbol[0]['nombre']);
    assert_count(2, $arbol[0]['hijos']);
    assert_same($camisas, $arbol[0]['hijos'][0]['id']);
    assert_same($pantalones, $arbol[0]['hijos'][1]['id']);
    assert_count(1, $arbol[0]['hijos'][0]['hijos']);
    assert_same($mangaLarga, $arbol[0]['hijos'][0]['hijos'][0]['id']);
    assert_same([], $arbol[0]['hijos'][1]['hijos']);

    assert_same($calzado, $arbol[1]['id']);
    assert_same([], $arbol[1]['hijos']);
    assert_key('hijos', $arbol[0]['hijos'][0]['hijos'][0]);
});

test('categorias: obtener devuelve la fila y aísla el negocio', function (): void {
    $db = categorias_prueba_preparar();

    $padre = categorias_prueba_sembrar($db, 1, 'Tecnología', 'tecnologia');
    $hijo = categorias_prueba_sembrar($db, 1, 'Celulares', 'celulares', $padre);
    categorias_prueba_producto($db, 1, $hijo, 'Telefono');

    $categoria = categorias_obtener($db, 1, $hijo);
    assert_not_null($categoria);
    assert_same('Celulares', $categoria['nombre']);
    assert_same('Tecnología', $categoria['padre_nombre']);
    assert_same(1, $categoria['producto_count']);

    $raiz = categorias_obtener($db, 1, $padre);
    assert_same(0, $raiz['producto_count']);
    assert_null($raiz['padre_nombre']);

    assert_null(categorias_obtener($db, 1, 999999));

    test_seed_negocio(2);
    assert_null(categorias_obtener($db, 2, $hijo));
    assert_count(0, categorias_listar($db, 2));
});

test('categorias: actualizar cambia nombre, slug, grupo, orden y activo', function (): void {
    $db = categorias_prueba_preparar();

    $id = categorias_crear($db, 1, ['nombre' => 'Ropa', 'grupo' => 'General', 'orden' => 5]);

    assert_true(categorias_actualizar($db, 1, $id, [
        'nombre' => '  Ropa de Niño  ',
        'grupo' => '  Infantil  ',
        'orden' => 2,
        'activo' => 0,
    ]));

    $categoria = categorias_obtener($db, 1, $id);
    assert_same('Ropa de Niño', $categoria['nombre']);
    assert_same('ropa-de-nino', $categoria['slug']);
    assert_same('Infantil', $categoria['grupo']);
    assert_same(2, $categoria['orden']);
    assert_same(0, $categoria['activo']);

    // Actualización parcial: solo el estado, el resto se conserva.
    assert_true(categorias_actualizar($db, 1, $id, ['activo' => 1]));
    $categoria = categorias_obtener($db, 1, $id);
    assert_same(1, $categoria['activo']);
    assert_same('Ropa de Niño', $categoria['nombre']);
    assert_same('ropa-de-nino', $categoria['slug']);
    assert_same(2, $categoria['orden']);

    // Grupo vacío se guarda como NULL.
    assert_true(categorias_actualizar($db, 1, $id, ['grupo' => '   ']));
    assert_null(categorias_obtener($db, 1, $id)['grupo']);
});

test('categorias: rechaza un padre de otro negocio al crear y al actualizar', function (): void {
    $db = categorias_prueba_preparar();
    test_seed_negocio(2);

    $ajena = categorias_crear($db, 2, ['nombre' => 'Categoría ajena']);
    $propia = categorias_crear($db, 1, ['nombre' => 'Categoría propia']);

    $error = assert_throws(
        fn() => categorias_crear($db, 1, ['nombre' => 'Hija', 'padre_id' => $ajena]),
        RuntimeException::class
    );
    assert_contains('no pertenece', $error->getMessage());

    $error = assert_throws(
        fn() => categorias_actualizar($db, 1, $propia, ['padre_id' => $ajena]),
        RuntimeException::class
    );
    assert_contains('no pertenece', $error->getMessage());
    assert_null(categorias_obtener($db, 1, $propia)['padre_id']);
});

test('categorias: rechaza ciclos al mover una categoría bajo su descendiente', function (): void {
    $db = categorias_prueba_preparar();

    $raiz = categorias_crear($db, 1, ['nombre' => 'Raíz']);
    $hija = categorias_crear($db, 1, ['nombre' => 'Hija', 'padre_id' => $raiz]);
    $nieta = categorias_crear($db, 1, ['nombre' => 'Nieta', 'padre_id' => $hija]);

    $error = assert_throws(
        fn() => categorias_actualizar($db, 1, $raiz, ['padre_id' => $nieta]),
        RuntimeException::class
    );
    assert_contains('ciclo', $error->getMessage());

    assert_throws(
        fn() => categorias_actualizar($db, 1, $raiz, ['padre_id' => $raiz]),
        RuntimeException::class
    );
    assert_null(categorias_obtener($db, 1, $raiz)['padre_id']);
    assert_same($raiz, categorias_obtener($db, 1, $hija)['padre_id']);
});

test('categorias: rechaza superar tres niveles de profundidad', function (): void {
    $db = categorias_prueba_preparar();

    $n1 = categorias_crear($db, 1, ['nombre' => 'Nivel 1']);
    $n2 = categorias_crear($db, 1, ['nombre' => 'Nivel 2', 'padre_id' => $n1]);
    $n3 = categorias_crear($db, 1, ['nombre' => 'Nivel 3', 'padre_id' => $n2]);

    $error = assert_throws(
        fn() => categorias_crear($db, 1, ['nombre' => 'Nivel 4', 'padre_id' => $n3]),
        RuntimeException::class
    );
    assert_contains('3 niveles', $error->getMessage());
    assert_same('Nivel 3', categorias_obtener($db, 1, $n3)['nombre']);

    // Un movimiento que empuja el subárbol más allá del tercer nivel también falla.
    $otra = categorias_crear($db, 1, ['nombre' => 'Otra raíz']);
    $otraHija = categorias_crear($db, 1, ['nombre' => 'Otra hija', 'padre_id' => $otra]);

    $error = assert_throws(
        fn() => categorias_actualizar($db, 1, $n1, ['padre_id' => $otraHija]),
        RuntimeException::class
    );
    assert_contains('tercer nivel', $error->getMessage());
    assert_null(categorias_obtener($db, 1, $n1)['padre_id']);
});

test('categorias: elimina una categoría sin hijos ni productos', function (): void {
    $db = categorias_prueba_preparar();

    $id = categorias_crear($db, 1, ['nombre' => 'Temporal']);

    assert_true(categorias_eliminar($db, 1, $id));
    assert_null(categorias_obtener($db, 1, $id));
    assert_count(0, categorias_listar($db, 1));
});

test('categorias: no elimina una categoría con productos asociados', function (): void {
    $db = categorias_prueba_preparar();

    $id = categorias_crear($db, 1, ['nombre' => 'Con productos']);
    categorias_prueba_producto($db, 1, $id, 'Producto uno');

    $error = assert_throws(fn() => categorias_eliminar($db, 1, $id), RuntimeException::class);
    assert_contains('productos', $error->getMessage());
    assert_not_null(categorias_obtener($db, 1, $id));
});

test('categorias: no elimina una categoría con subcategorías', function (): void {
    $db = categorias_prueba_preparar();

    $padre = categorias_crear($db, 1, ['nombre' => 'Padre']);
    $hijo = categorias_crear($db, 1, ['nombre' => 'Hijo', 'padre_id' => $padre]);

    $error = assert_throws(fn() => categorias_eliminar($db, 1, $padre), RuntimeException::class);
    assert_contains('subcategorías', $error->getMessage());
    assert_not_null(categorias_obtener($db, 1, $padre));

    assert_true(categorias_eliminar($db, 1, $hijo));
    assert_true(categorias_eliminar($db, 1, $padre));
});

test('categorias: reordenar aplica el orden e ignora ids de otro negocio', function (): void {
    $db = categorias_prueba_preparar();

    $alfa = categorias_crear($db, 1, ['nombre' => 'Alfa']);
    $beta = categorias_crear($db, 1, ['nombre' => 'Beta']);
    $gamma = categorias_crear($db, 1, ['nombre' => 'Gamma']);

    test_seed_negocio(2);
    $ajena = categorias_crear($db, 2, ['nombre' => 'Externa']);
    categorias_actualizar($db, 2, $ajena, ['orden' => 7]);

    assert_true(categorias_reordenar($db, 1, [$gamma, $ajena, $alfa, $beta]));

    $nombres = array_column(categorias_listar($db, 1), 'nombre');
    assert_same(['Gamma', 'Alfa', 'Beta'], $nombres);

    assert_same(1, categorias_obtener($db, 1, $gamma)['orden']);
    assert_same(3, categorias_obtener($db, 1, $alfa)['orden']);
    assert_same(4, categorias_obtener($db, 1, $beta)['orden']);
    assert_same(7, categorias_obtener($db, 2, $ajena)['orden']);
});

test('categorias: el filtro de activas aplica a listar y al árbol', function (): void {
    $db = categorias_prueba_preparar();

    $activa = categorias_crear($db, 1, ['nombre' => 'Activa']);
    $padreInactivo = categorias_crear($db, 1, ['nombre' => 'Padre inactivo']);
    $hijoActivo = categorias_crear($db, 1, ['nombre' => 'Hijo activo', 'padre_id' => $padreInactivo]);
    categorias_actualizar($db, 1, $padreInactivo, ['activo' => 0]);

    assert_count(3, categorias_listar($db, 1));

    $listaActivas = categorias_listar($db, 1, true);
    assert_count(2, $listaActivas);
    assert_same(['Activa', 'Hijo activo'], array_column($listaActivas, 'nombre'));

    $arbolCompleto = categorias_arbol($db, 1);
    assert_count(2, $arbolCompleto);

    $arbolActivas = categorias_arbol($db, 1, true);
    assert_count(2, $arbolActivas);
    assert_same(['Activa', 'Hijo activo'], array_column($arbolActivas, 'nombre'));
    assert_same($hijoActivo, $arbolActivas[1]['id']);
    assert_same([], $arbolActivas[1]['hijos']);
});

test('categorias: el slug no se repite aunque el nombre difiera en acentos o mayúsculas', function (): void {
    $db = categorias_prueba_preparar();

    // El índice heredado uk_nombre_bss compara sin distinguir acentos ni
    // mayúsculas, así que no permite guardar dos nombres como 'Café' y 'Cafe'
    // en el mismo negocio. La unicidad del slug se comprueba en la API que usa
    // la creación, con esas mismas variantes de nombre.
    $existente = categorias_prueba_sembrar($db, 1, 'Café', 'cafe');

    assert_same('cafe-2', categorias_slug($db, 1, 'CAFÉ'));
    assert_same('cafe-2', categorias_slug($db, 1, 'Cafe'));
    assert_same('cafe-2', categorias_slug($db, 1, '  café  '));
    assert_same('cafe', categorias_slug($db, 1, 'CAFÉ', $existente));

    // Un slug explícito con otra caja también recibe sufijo.
    $nueva = categorias_crear($db, 1, ['nombre' => 'Cafetería', 'slug' => 'CAFÉ']);
    assert_same('cafe-2', categorias_obtener($db, 1, $nueva)['slug']);
    assert_same('cafe-3', categorias_slug($db, 1, 'Cafe'));
});
