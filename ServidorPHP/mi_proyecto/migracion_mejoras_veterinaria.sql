-- Veterinaria UTS feature migration (run once against database app)
-- Adds pet image metadata, product image metadata, and clinical history.
ALTER TABLE mascotas
    ADD COLUMN foto_url VARCHAR(500) NULL AFTER edad;

ALTER TABLE productos
    ADD COLUMN imagen_url VARCHAR(500) NULL AFTER descripcion;

CREATE TABLE IF NOT EXISTS historial_medico (
    id INT AUTO_INCREMENT PRIMARY KEY,
    mascota_id INT NOT NULL,
    usuario_id INT NOT NULL,
    tipo VARCHAR(50) NOT NULL,
    descripcion VARCHAR(1000) NOT NULL,
    fecha_evento DATE NOT NULL,
    proxima_fecha DATE NULL,
    fecha_creacion TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_historial_mascota_fecha (mascota_id, fecha_evento),
    CONSTRAINT fk_historial_mascota FOREIGN KEY (mascota_id)
        REFERENCES mascotas(id) ON DELETE CASCADE,
    CONSTRAINT fk_historial_usuario FOREIGN KEY (usuario_id)
        REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Appointment status values remain textual for compatibility with existing app data.
-- Permit a new booking after an appointment is cancelled.
ALTER TABLE citas
    DROP INDEX uq_citas_fecha_hora,
    ADD INDEX idx_citas_fecha_hora (fecha, hora);

-- Accessory catalog seed. Safe to run after the ALTER statements; each name
-- is inserted only when it does not already exist.
INSERT INTO productos (nombre,categoria,descripcion,precio,activo)
SELECT 'Correa resistente para perro','Accesorios','Correa ajustable de nylon para paseos diarios.',28900,1
WHERE NOT EXISTS (SELECT 1 FROM productos WHERE nombre='Correa resistente para perro');
INSERT INTO productos (nombre,categoria,descripcion,precio,activo)
SELECT 'Arnés ajustable acolchado','Accesorios','Arnés cómodo con ajuste seguro para perros pequeños y medianos.',45900,1
WHERE NOT EXISTS (SELECT 1 FROM productos WHERE nombre='Arnés ajustable acolchado');
INSERT INTO productos (nombre,categoria,descripcion,precio,activo)
SELECT 'Placa identificadora','Accesorios','Placa para grabar el nombre de la mascota y un teléfono de contacto.',12000,1
WHERE NOT EXISTS (SELECT 1 FROM productos WHERE nombre='Placa identificadora');
INSERT INTO productos (nombre,categoria,descripcion,precio,activo)
SELECT 'Cama acolchada para mascota','Accesorios','Cama suave y lavable para perros o gatos.',89900,1
WHERE NOT EXISTS (SELECT 1 FROM productos WHERE nombre='Cama acolchada para mascota');
INSERT INTO productos (nombre,categoria,descripcion,precio,activo)
SELECT 'Comedero doble antideslizante','Accesorios','Platos para alimento y agua con base antideslizante.',37900,1
WHERE NOT EXISTS (SELECT 1 FROM productos WHERE nombre='Comedero doble antideslizante');
INSERT INTO productos (nombre,categoria,descripcion,precio,activo)
SELECT 'Transportadora mediana','Accesorios','Guacal ventilado para transportar mascotas pequeñas y medianas.',129900,1
WHERE NOT EXISTS (SELECT 1 FROM productos WHERE nombre='Transportadora mediana');
INSERT INTO productos (nombre,categoria,descripcion,precio,activo)
SELECT 'Cepillo desenredante','Higiene','Cepillo para retirar pelo suelto durante el cuidado en casa.',24900,1
WHERE NOT EXISTS (SELECT 1 FROM productos WHERE nombre='Cepillo desenredante');
INSERT INTO productos (nombre,categoria,descripcion,precio,activo)
SELECT 'Bolsas higiénicas x60','Higiene','Rollo de 60 bolsas para recoger residuos durante el paseo.',15900,1
WHERE NOT EXISTS (SELECT 1 FROM productos WHERE nombre='Bolsas higiénicas x60');
INSERT INTO productos (nombre,categoria,descripcion,precio,activo)
SELECT 'Rascador compacto para gatos','Juguetes','Rascador estable para juego y cuidado de las uñas.',54900,1
WHERE NOT EXISTS (SELECT 1 FROM productos WHERE nombre='Rascador compacto para gatos');
INSERT INTO productos (nombre,categoria,descripcion,precio,activo)
SELECT 'Manta suave para mascota','Accesorios','Manta liviana para cama, guacal o sofá.',32900,1
WHERE NOT EXISTS (SELECT 1 FROM productos WHERE nombre='Manta suave para mascota');
