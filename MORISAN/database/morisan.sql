CREATE DATABASE IF NOT EXISTS morisan_db
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE morisan_db;

CREATE TABLE IF NOT EXISTS usuarios (
  id INT NOT NULL AUTO_INCREMENT,
  nombre VARCHAR(100) NOT NULL,
  correo VARCHAR(150) NOT NULL,
  password VARCHAR(255) NOT NULL,
  rol ENUM('administrador', 'captura') NOT NULL DEFAULT 'administrador',
  activo TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY correo (correo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP PROCEDURE IF EXISTS morisan_preparar;

DELIMITER $$

CREATE PROCEDURE morisan_preparar()
BEGIN
  IF EXISTS (
    SELECT 1 FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios'
  ) AND NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'rol'
  ) THEN
    ALTER TABLE usuarios
      ADD COLUMN rol ENUM('administrador', 'captura') NOT NULL DEFAULT 'administrador' AFTER password;
  END IF;

  IF EXISTS (
    SELECT 1 FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios'
  ) AND NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'activo'
  ) THEN
    ALTER TABLE usuarios
      ADD COLUMN activo TINYINT(1) NOT NULL DEFAULT 1 AFTER rol;
  END IF;

  -- La conciliación anterior usaba usuario_id. Se conserva con otro nombre.
  IF EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'conciliaciones' AND COLUMN_NAME = 'usuario_id'
  ) AND NOT EXISTS (
    SELECT 1 FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'conciliaciones_respaldo'
  ) THEN
    RENAME TABLE conciliaciones TO conciliaciones_respaldo;
  END IF;

  IF EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'movimientos' AND COLUMN_NAME = 'conciliacion_id'
  ) THEN
    DROP TABLE movimientos;
  END IF;

  IF EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'resultados' AND COLUMN_NAME = 'conciliacion_id'
  ) THEN
    DROP TABLE resultados;
  END IF;
END$$

DELIMITER ;

CALL morisan_preparar();
DROP PROCEDURE morisan_preparar;

CREATE TABLE IF NOT EXISTS contribuyentes (
  id_contribuyente INT NOT NULL AUTO_INCREMENT,
  rfc VARCHAR(13) NOT NULL,
  nombre_razon_social VARCHAR(200) NOT NULL,
  activo TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id_contribuyente),
  UNIQUE KEY rfc (rfc)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS conciliaciones (
  id_conciliacion INT NOT NULL AUTO_INCREMENT,
  id_contribuyente INT NOT NULL,
  id_usuario INT NOT NULL,
  tipo_periodo ENUM('mensual', 'bimestral', 'anual') NOT NULL DEFAULT 'mensual',
  fecha_inicio DATE NOT NULL,
  fecha_fin DATE NOT NULL,
  fecha_ejecucion DATETIME NOT NULL,
  estado ENUM('Conciliado', 'Con diferencias', 'Con omisiones', 'Revisar') NOT NULL DEFAULT 'Revisar',
  PRIMARY KEY (id_conciliacion),
  KEY idx_conciliacion_contribuyente (id_contribuyente),
  KEY idx_conciliacion_usuario (id_usuario),
  CONSTRAINT fk_conciliacion_contribuyente FOREIGN KEY (id_contribuyente) REFERENCES contribuyentes (id_contribuyente),
  CONSTRAINT fk_conciliacion_usuario FOREIGN KEY (id_usuario) REFERENCES usuarios (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS archivos_importados (
  id_archivo INT NOT NULL AUTO_INCREMENT,
  id_conciliacion INT NOT NULL,
  tipo_fuente ENUM('fiscal', 'contable', 'bancario') NOT NULL,
  nombre_archivo VARCHAR(255) NOT NULL,
  formato VARCHAR(10) NOT NULL,
  fecha_carga DATETIME NOT NULL,
  estado_importacion ENUM('procesado', 'con_errores', 'omitido') NOT NULL DEFAULT 'procesado',
  observacion TEXT NULL,
  ruta_archivo VARCHAR(255) NULL,
  PRIMARY KEY (id_archivo),
  KEY idx_archivo_conciliacion (id_conciliacion),
  CONSTRAINT fk_archivo_conciliacion FOREIGN KEY (id_conciliacion) REFERENCES conciliaciones (id_conciliacion) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cfdi (
  id_cfdi INT NOT NULL AUTO_INCREMENT,
  id_contribuyente INT NOT NULL,
  id_archivo INT NOT NULL,
  uuid CHAR(36) NOT NULL,
  folio VARCHAR(50) NOT NULL,
  rfc_emisor VARCHAR(13) NOT NULL,
  rfc_receptor VARCHAR(13) NOT NULL,
  fecha_emision DATETIME NULL,
  tipo_comprobante VARCHAR(15) NOT NULL,
  metodo_pago VARCHAR(5) NULL,
  importe_total DECIMAL(18, 6) NOT NULL,
  impuestos_trasladados DECIMAL(18, 6) NULL,
  impuestos_retenidos DECIMAL(18, 6) NULL,
  moneda CHAR(3) NOT NULL DEFAULT 'MXN',
  PRIMARY KEY (id_cfdi),
  KEY idx_cfdi_contribuyente (id_contribuyente),
  KEY idx_cfdi_archivo (id_archivo),
  KEY idx_cfdi_uuid (uuid),
  CONSTRAINT fk_cfdi_contribuyente FOREIGN KEY (id_contribuyente) REFERENCES contribuyentes (id_contribuyente),
  CONSTRAINT fk_cfdi_archivo FOREIGN KEY (id_archivo) REFERENCES archivos_importados (id_archivo) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pagos (
  id_pago INT NOT NULL AUTO_INCREMENT,
  id_contribuyente INT NOT NULL,
  id_archivo INT NOT NULL,
  id_cfdi_rep INT NULL,
  fecha_pago DATETIME NULL,
  importe_pago DECIMAL(18, 6) NOT NULL,
  moneda CHAR(3) NOT NULL DEFAULT 'MXN',
  referencia_pago VARCHAR(100) NOT NULL,
  PRIMARY KEY (id_pago),
  KEY idx_pago_contribuyente (id_contribuyente),
  KEY idx_pago_archivo (id_archivo),
  KEY idx_pago_rep (id_cfdi_rep),
  CONSTRAINT fk_pago_contribuyente FOREIGN KEY (id_contribuyente) REFERENCES contribuyentes (id_contribuyente),
  CONSTRAINT fk_pago_archivo FOREIGN KEY (id_archivo) REFERENCES archivos_importados (id_archivo) ON DELETE CASCADE,
  CONSTRAINT fk_pago_cfdi FOREIGN KEY (id_cfdi_rep) REFERENCES cfdi (id_cfdi) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS aplicaciones_pago (
  id_aplicacion INT NOT NULL AUTO_INCREMENT,
  id_pago INT NOT NULL,
  id_cfdi_factura INT NOT NULL,
  numero_parcialidad INT NOT NULL,
  importe_aplicado DECIMAL(18, 6) NOT NULL,
  saldo_anterior DECIMAL(18, 6) NOT NULL,
  saldo_pendiente DECIMAL(18, 6) NOT NULL,
  PRIMARY KEY (id_aplicacion),
  KEY idx_aplicacion_pago (id_pago),
  KEY idx_aplicacion_factura (id_cfdi_factura),
  CONSTRAINT fk_aplicacion_pago FOREIGN KEY (id_pago) REFERENCES pagos (id_pago) ON DELETE CASCADE,
  CONSTRAINT fk_aplicacion_factura FOREIGN KEY (id_cfdi_factura) REFERENCES cfdi (id_cfdi) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS registros_contables (
  id_registro_contable INT NOT NULL AUTO_INCREMENT,
  id_archivo INT NOT NULL,
  fecha_registro DATE NULL,
  referencia_poliza VARCHAR(100) NOT NULL,
  cuenta_contable VARCHAR(100) NOT NULL,
  concepto VARCHAR(255) NOT NULL,
  cargo DECIMAL(18, 6) NOT NULL DEFAULT 0,
  abono DECIMAL(18, 6) NOT NULL DEFAULT 0,
  uuid_referencia CHAR(36) NULL,
  PRIMARY KEY (id_registro_contable),
  KEY idx_registro_archivo (id_archivo),
  CONSTRAINT fk_registro_archivo FOREIGN KEY (id_archivo) REFERENCES archivos_importados (id_archivo) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS movimientos_bancarios (
  id_movimiento INT NOT NULL AUTO_INCREMENT,
  id_archivo INT NOT NULL,
  fecha_movimiento DATE NULL,
  tipo_movimiento ENUM('deposito', 'retiro') NOT NULL,
  importe DECIMAL(18, 6) NOT NULL,
  moneda CHAR(3) NOT NULL DEFAULT 'MXN',
  referencia_bancaria VARCHAR(100) NOT NULL,
  concepto VARCHAR(255) NOT NULL,
  PRIMARY KEY (id_movimiento),
  KEY idx_movimiento_archivo (id_archivo),
  CONSTRAINT fk_movimiento_archivo FOREIGN KEY (id_archivo) REFERENCES archivos_importados (id_archivo) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS coincidencias (
  id_coincidencia INT NOT NULL AUTO_INCREMENT,
  id_conciliacion INT NOT NULL,
  criterio_coincidencia VARCHAR(150) NOT NULL,
  fecha_deteccion DATETIME NOT NULL,
  PRIMARY KEY (id_coincidencia),
  KEY idx_coincidencia_conciliacion (id_conciliacion),
  CONSTRAINT fk_coincidencia_conciliacion FOREIGN KEY (id_conciliacion) REFERENCES conciliaciones (id_conciliacion) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS detalle_coincidencias (
  id_detalle INT NOT NULL AUTO_INCREMENT,
  id_coincidencia INT NOT NULL,
  id_cfdi INT NULL,
  id_pago INT NULL,
  id_registro_contable INT NULL,
  id_movimiento INT NULL,
  PRIMARY KEY (id_detalle),
  KEY idx_detalle_coincidencia (id_coincidencia),
  KEY idx_detalle_cfdi (id_cfdi),
  KEY idx_detalle_pago (id_pago),
  KEY idx_detalle_registro (id_registro_contable),
  KEY idx_detalle_movimiento (id_movimiento),
  CONSTRAINT fk_detalle_coincidencia FOREIGN KEY (id_coincidencia) REFERENCES coincidencias (id_coincidencia) ON DELETE CASCADE,
  CONSTRAINT fk_detalle_cfdi FOREIGN KEY (id_cfdi) REFERENCES cfdi (id_cfdi) ON DELETE SET NULL,
  CONSTRAINT fk_detalle_pago FOREIGN KEY (id_pago) REFERENCES pagos (id_pago) ON DELETE SET NULL,
  CONSTRAINT fk_detalle_registro FOREIGN KEY (id_registro_contable) REFERENCES registros_contables (id_registro_contable) ON DELETE SET NULL,
  CONSTRAINT fk_detalle_movimiento FOREIGN KEY (id_movimiento) REFERENCES movimientos_bancarios (id_movimiento) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS diferencias (
  id_diferencia INT NOT NULL AUTO_INCREMENT,
  id_conciliacion INT NOT NULL,
  tipo_diferencia VARCHAR(50) NOT NULL,
  descripcion TEXT NOT NULL,
  uuid_referencia CHAR(36) NULL,
  referencia_contable VARCHAR(100) NULL,
  referencia_bancaria VARCHAR(100) NULL,
  importe_fiscal DECIMAL(18, 6) NULL,
  importe_contable DECIMAL(18, 6) NULL,
  importe_bancario DECIMAL(18, 6) NULL,
  estado_revision ENUM('pendiente', 'revisado', 'justificado') NOT NULL DEFAULT 'pendiente',
  explicacion TEXT NULL,
  id_usuario_revision INT NULL,
  fecha_revision DATETIME NULL,
  rfc VARCHAR(13) NULL,
  fecha DATE NULL,
  PRIMARY KEY (id_diferencia),
  KEY idx_diferencia_conciliacion (id_conciliacion),
  KEY idx_diferencia_revisor (id_usuario_revision),
  CONSTRAINT fk_diferencia_conciliacion FOREIGN KEY (id_conciliacion) REFERENCES conciliaciones (id_conciliacion) ON DELETE CASCADE,
  CONSTRAINT fk_diferencia_usuario FOREIGN KEY (id_usuario_revision) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO usuarios (nombre, correo, password, rol, activo)
SELECT 'Irving', 'admin@gmail.com', 'admin123', 'administrador', 1
WHERE NOT EXISTS (
  SELECT 1 FROM usuarios WHERE correo = 'admin@gmail.com'
);
