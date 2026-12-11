-- OdontoSmart: evita que dos operaciones concurrentes creen el mismo producto.
-- Respalde la base en phpMyAdmin antes de ejecutar.
-- Es una migración de una sola ejecución. Si existen productos duplicados
-- en la misma categoría, primero hay que resolverlos SIN borrar ventas.
ALTER TABLE productos
    ADD UNIQUE KEY uk_producto_categoria_nombre (id_categoria, nombre);
