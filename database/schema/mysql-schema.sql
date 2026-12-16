/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;
DROP TABLE IF EXISTS `acceso_evento_sync`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `acceso_evento_sync` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `inscripcion_systeme_id` bigint(20) DEFAULT NULL,
  `persona_id` bigint(20) DEFAULT NULL,
  `programa_id` bigint(20) DEFAULT NULL,
  `accion` varchar(10) NOT NULL,
  `fecha_aproximada` tinyint(1) NOT NULL DEFAULT 0,
  `ocurrido_en` datetime(6) NOT NULL,
  `detectado_en` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  PRIMARY KEY (`id`),
  KEY `acceso_evento_sync_ocurrido_index` (`ocurrido_en`),
  KEY `acceso_evento_sync_persona_programa_index` (`persona_id`,`programa_id`),
  KEY `acceso_evento_sync_inscripcion_index` (`inscripcion_systeme_id`),
  KEY `acceso_evento_sync_programa_fk` (`programa_id`),
  CONSTRAINT `acceso_evento_sync_inscripcion_fk` FOREIGN KEY (`inscripcion_systeme_id`) REFERENCES `inscripcion_systeme` (`id`) ON DELETE SET NULL,
  CONSTRAINT `acceso_evento_sync_persona_fk` FOREIGN KEY (`persona_id`) REFERENCES `persona` (`id`) ON DELETE SET NULL,
  CONSTRAINT `acceso_evento_sync_programa_fk` FOREIGN KEY (`programa_id`) REFERENCES `programa` (`id`) ON DELETE SET NULL,
  CONSTRAINT `acceso_evento_sync_accion` CHECK (`accion` in ('alta','baja'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `acceso_movimiento`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `acceso_movimiento` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `persona_id` bigint(20) NOT NULL,
  `programa_id` bigint(20) NOT NULL,
  `accion` varchar(20) NOT NULL,
  `motivo` text NOT NULL,
  `inscripcion_systeme_id` bigint(20) DEFAULT NULL,
  `id_systeme_inscripcion` varchar(255) DEFAULT NULL,
  `etiquetas` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`etiquetas`)),
  `operacion_id` bigint(20) DEFAULT NULL,
  `usuario_id` bigint(20) DEFAULT NULL,
  `ocurrido_en` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  PRIMARY KEY (`id`),
  KEY `acceso_movimiento_persona_programa_index` (`persona_id`,`programa_id`),
  KEY `acceso_movimiento_ocurrido_index` (`ocurrido_en`),
  KEY `acceso_movimiento_programa_fk` (`programa_id`),
  KEY `acceso_movimiento_inscripcion_systeme_fk` (`inscripcion_systeme_id`),
  KEY `acceso_movimiento_operacion_fk` (`operacion_id`),
  KEY `acceso_movimiento_usuario_fk` (`usuario_id`),
  CONSTRAINT `acceso_movimiento_inscripcion_systeme_fk` FOREIGN KEY (`inscripcion_systeme_id`) REFERENCES `inscripcion_systeme` (`id`) ON DELETE SET NULL,
  CONSTRAINT `acceso_movimiento_operacion_fk` FOREIGN KEY (`operacion_id`) REFERENCES `operacion_systeme` (`id`) ON DELETE SET NULL,
  CONSTRAINT `acceso_movimiento_persona_fk` FOREIGN KEY (`persona_id`) REFERENCES `persona` (`id`),
  CONSTRAINT `acceso_movimiento_programa_fk` FOREIGN KEY (`programa_id`) REFERENCES `programa` (`id`),
  CONSTRAINT `acceso_movimiento_usuario_fk` FOREIGN KEY (`usuario_id`) REFERENCES `usuario` (`id`) ON DELETE SET NULL,
  CONSTRAINT `acceso_movimiento_accion` CHECK (`accion` in ('otorgar','retirar'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `actividad_leccion`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `actividad_leccion` (
  `inscripcion_id` bigint(20) NOT NULL,
  `leccion_id` bigint(20) NOT NULL,
  `avance_pct` decimal(5,2) NOT NULL CHECK (`avance_pct` between 0 and 100),
  `tiempo_min` int(11) NOT NULL DEFAULT 0 CHECK (`tiempo_min` >= 0),
  `ultimo_acceso` datetime(6) DEFAULT NULL,
  `completada_en` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`inscripcion_id`,`leccion_id`),
  KEY `leccion_id` (`leccion_id`),
  CONSTRAINT `actividad_leccion_ibfk_1` FOREIGN KEY (`inscripcion_id`) REFERENCES `inscripcion` (`id`),
  CONSTRAINT `actividad_leccion_ibfk_2` FOREIGN KEY (`leccion_id`) REFERENCES `leccion` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `asistencia`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `asistencia` (
  `sesion_id` bigint(20) NOT NULL,
  `inscripcion_id` bigint(20) NOT NULL,
  `cohorte_id` bigint(20) NOT NULL,
  `estado` varchar(255) NOT NULL CHECK (`estado` in ('presente','ausente','sin_registrar')),
  `minutos_conectados` int(11) DEFAULT NULL CHECK (`minutos_conectados` >= 0),
  `justificacion` varchar(255) DEFAULT NULL,
  `evidencia_url` varchar(2048) DEFAULT NULL,
  PRIMARY KEY (`sesion_id`,`inscripcion_id`),
  KEY `sesion_id` (`sesion_id`,`cohorte_id`),
  KEY `inscripcion_id` (`inscripcion_id`,`cohorte_id`),
  CONSTRAINT `asistencia_ibfk_1` FOREIGN KEY (`sesion_id`, `cohorte_id`) REFERENCES `sesion` (`id`, `cohorte_id`),
  CONSTRAINT `asistencia_ibfk_2` FOREIGN KEY (`inscripcion_id`, `cohorte_id`) REFERENCES `inscripcion` (`id`, `cohorte_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `auditoria_acceso`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `auditoria_acceso` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `origen` varchar(20) NOT NULL DEFAULT 'usuario',
  `usuario_id` bigint(20) DEFAULT NULL,
  `empresa_id` bigint(20) DEFAULT NULL,
  `accion` varchar(255) NOT NULL CHECK (`accion` in ('consulta','exportacion','creacion','modificacion','eliminacion')),
  `recurso` varchar(255) NOT NULL,
  `registro_id` varchar(255) DEFAULT NULL,
  `detalle` longtext DEFAULT NULL CHECK (json_valid(`detalle`)),
  `ocurrido_en` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  PRIMARY KEY (`id`),
  KEY `usuario_id` (`usuario_id`),
  KEY `empresa_id` (`empresa_id`),
  KEY `auditoria_acceso_ocurrido_index` (`ocurrido_en`),
  KEY `auditoria_acceso_recurso_index` (`recurso`),
  CONSTRAINT `auditoria_acceso_ibfk_1` FOREIGN KEY (`usuario_id`) REFERENCES `usuario` (`id`),
  CONSTRAINT `auditoria_acceso_ibfk_2` FOREIGN KEY (`empresa_id`) REFERENCES `empresa` (`id`),
  CONSTRAINT `auditoria_acceso_origen` CHECK (`origen` in ('usuario','sistema')),
  CONSTRAINT `auditoria_acceso_actor` CHECK (`origen` = 'sistema' or `usuario_id` is not null)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `cache`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `cache` (
  `key` varchar(255) NOT NULL,
  `value` mediumtext NOT NULL,
  `expiration` int(11) NOT NULL,
  PRIMARY KEY (`key`),
  KEY `cache_expiration_index` (`expiration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `cache_locks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `cache_locks` (
  `key` varchar(255) NOT NULL,
  `owner` varchar(255) NOT NULL,
  `expiration` int(11) NOT NULL,
  PRIMARY KEY (`key`),
  KEY `cache_locks_expiration_index` (`expiration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `carga_nomina`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `carga_nomina` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `empresa_id` bigint(20) NOT NULL,
  `cupo_contrato_id` bigint(20) DEFAULT NULL,
  `archivo_ruta` varchar(500) NOT NULL,
  `nombre_original` varchar(255) NOT NULL,
  `archivo_hash` char(64) NOT NULL,
  `tamano_bytes` int(10) unsigned NOT NULL,
  `separador` char(1) NOT NULL,
  `declaracion_version` varchar(50) NOT NULL,
  `declaracion_texto` text NOT NULL,
  `declaracion_aceptada_en` datetime(6) NOT NULL,
  `estado` varchar(30) NOT NULL DEFAULT 'previsualizada',
  `total_filas` int(10) unsigned NOT NULL DEFAULT 0,
  `filas_validas` int(10) unsigned NOT NULL DEFAULT 0,
  `filas_con_error` int(10) unsigned NOT NULL DEFAULT 0,
  `filas_procesadas` int(10) unsigned NOT NULL DEFAULT 0,
  `filas_fallidas` int(10) unsigned NOT NULL DEFAULT 0,
  `error_general` text DEFAULT NULL,
  `subida_por` bigint(20) DEFAULT NULL,
  `confirmada_por` bigint(20) DEFAULT NULL,
  `confirmada_en` datetime(6) DEFAULT NULL,
  `procesada_en` datetime(6) DEFAULT NULL,
  `creada_en` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  `actualizada_en` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  PRIMARY KEY (`id`),
  KEY `carga_nomina_empresa_hash_index` (`empresa_id`,`archivo_hash`),
  KEY `carga_nomina_empresa_fecha_index` (`empresa_id`,`creada_en`),
  KEY `carga_nomina_cupo_fk` (`cupo_contrato_id`),
  KEY `carga_nomina_subida_por_fk` (`subida_por`),
  KEY `carga_nomina_confirmada_por_fk` (`confirmada_por`),
  CONSTRAINT `carga_nomina_confirmada_por_fk` FOREIGN KEY (`confirmada_por`) REFERENCES `usuario` (`id`) ON DELETE SET NULL,
  CONSTRAINT `carga_nomina_cupo_fk` FOREIGN KEY (`cupo_contrato_id`) REFERENCES `cupo_contrato` (`id`),
  CONSTRAINT `carga_nomina_empresa_fk` FOREIGN KEY (`empresa_id`) REFERENCES `empresa` (`id`),
  CONSTRAINT `carga_nomina_subida_por_fk` FOREIGN KEY (`subida_por`) REFERENCES `usuario` (`id`) ON DELETE SET NULL,
  CONSTRAINT `carga_nomina_estado` CHECK (`estado` in ('previsualizada','en_cola','procesando','completada','completada_con_errores','fallida','descartada')),
  CONSTRAINT `carga_nomina_separador` CHECK (`separador` in (';',',')),
  CONSTRAINT `carga_nomina_totales` CHECK (`filas_validas` + `filas_con_error` <= `total_filas` and `filas_procesadas` + `filas_fallidas` <= `filas_validas`),
  CONSTRAINT `carga_nomina_confirmacion` CHECK (`estado` in ('previsualizada','descartada') or `confirmada_en` is not null)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `carga_nomina_fila`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `carga_nomina_fila` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `carga_nomina_id` bigint(20) NOT NULL,
  `numero_fila` int(10) unsigned NOT NULL,
  `datos_crudos` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`datos_crudos`)),
  `rut` varchar(12) DEFAULT NULL,
  `nombres` varchar(255) DEFAULT NULL,
  `apellidos` varchar(255) DEFAULT NULL,
  `email` varchar(255) DEFAULT NULL,
  `telefono` varchar(50) DEFAULT NULL,
  `cargo` varchar(255) DEFAULT NULL,
  `area` varchar(255) DEFAULT NULL,
  `nivel_jerarquico` varchar(20) DEFAULT NULL,
  `centro_costo` varchar(255) DEFAULT NULL,
  `fecha_inicio` date DEFAULT NULL,
  `estado_validacion` varchar(20) NOT NULL,
  `errores` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`errores`)),
  `avisos` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`avisos`)),
  `persona_existente_id` bigint(20) DEFAULT NULL,
  `accion_persona` varchar(20) DEFAULT NULL,
  `estado_proceso` varchar(20) NOT NULL DEFAULT 'pendiente',
  `error_proceso` text DEFAULT NULL,
  `persona_id` bigint(20) DEFAULT NULL,
  `historial_laboral_id` bigint(20) DEFAULT NULL,
  `licencia_id` bigint(20) DEFAULT NULL,
  `operacion_systeme_id` bigint(20) DEFAULT NULL,
  `procesada_en` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `carga_nomina_fila_numero_unique` (`carga_nomina_id`,`numero_fila`),
  KEY `carga_nomina_fila_validacion_index` (`carga_nomina_id`,`estado_validacion`),
  KEY `carga_nomina_fila_persona_index` (`persona_id`),
  KEY `carga_nomina_fila_existente_fk` (`persona_existente_id`),
  KEY `carga_nomina_fila_vinculo_fk` (`historial_laboral_id`),
  KEY `carga_nomina_fila_licencia_fk` (`licencia_id`),
  KEY `carga_nomina_fila_operacion_fk` (`operacion_systeme_id`),
  CONSTRAINT `carga_nomina_fila_carga_fk` FOREIGN KEY (`carga_nomina_id`) REFERENCES `carga_nomina` (`id`),
  CONSTRAINT `carga_nomina_fila_existente_fk` FOREIGN KEY (`persona_existente_id`) REFERENCES `persona` (`id`) ON DELETE SET NULL,
  CONSTRAINT `carga_nomina_fila_licencia_fk` FOREIGN KEY (`licencia_id`) REFERENCES `licencia` (`id`) ON DELETE SET NULL,
  CONSTRAINT `carga_nomina_fila_operacion_fk` FOREIGN KEY (`operacion_systeme_id`) REFERENCES `operacion_systeme` (`id`) ON DELETE SET NULL,
  CONSTRAINT `carga_nomina_fila_persona_fk` FOREIGN KEY (`persona_id`) REFERENCES `persona` (`id`),
  CONSTRAINT `carga_nomina_fila_vinculo_fk` FOREIGN KEY (`historial_laboral_id`) REFERENCES `historial_laboral` (`id`) ON DELETE SET NULL,
  CONSTRAINT `carga_nomina_fila_validacion` CHECK (`estado_validacion` in ('valida','con_error')),
  CONSTRAINT `carga_nomina_fila_proceso` CHECK (`estado_proceso` in ('pendiente','procesada','omitida','fallida')),
  CONSTRAINT `carga_nomina_fila_accion` CHECK (`accion_persona` is null or `accion_persona` in ('crear','actualizar')),
  CONSTRAINT `carga_nomina_fila_nivel` CHECK (`nivel_jerarquico` is null or `nivel_jerarquico` in ('operativo','supervisor','jefatura','subgerencia','gerencia')),
  CONSTRAINT `carga_nomina_fila_rut` CHECK (`rut` is null or `rut` regexp '^[0-9]{7,8}-[0-9K]$'),
  CONSTRAINT `carga_nomina_fila_email` CHECK (`email` is null or `email` = lcase(trim(`email`))),
  CONSTRAINT `carga_nomina_fila_coherencia` CHECK ((`estado_validacion` = 'valida' or `estado_proceso` in ('pendiente','omitida')) and (`estado_proceso` <> 'procesada' or `persona_id` is not null))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `certificado`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `certificado` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `inscripcion_id` bigint(20) NOT NULL,
  `folio` varchar(255) NOT NULL,
  `fecha_emision` date NOT NULL,
  `fecha_vencimiento` date DEFAULT NULL,
  `url` varchar(2048) NOT NULL,
  `revocado` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `folio` (`folio`),
  KEY `inscripcion_id` (`inscripcion_id`),
  CONSTRAINT `certificado_ibfk_1` FOREIGN KEY (`inscripcion_id`) REFERENCES `inscripcion` (`id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`fecha_vencimiento` is null or `fecha_vencimiento` >= `fecha_emision`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `cohorte`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `cohorte` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `programa_id` bigint(20) NOT NULL,
  `empresa_id` bigint(20) DEFAULT NULL,
  `nombre` varchar(255) NOT NULL,
  `codigo` varchar(50) DEFAULT NULL,
  `fecha_inicio` date NOT NULL,
  `fecha_fin` date NOT NULL,
  `modalidad` varchar(255) NOT NULL CHECK (`modalidad` in ('online','presencial','mixto')),
  `sede_o_enlace` varchar(2048) DEFAULT NULL,
  `cupos` int(11) DEFAULT NULL CHECK (`cupos` > 0),
  `estado` varchar(255) NOT NULL DEFAULT 'planificada',
  `contenidos_a_medida` tinyint(1) NOT NULL DEFAULT 0,
  `codigo_sence` varchar(255) DEFAULT NULL,
  `folio_accion_sence` varchar(255) DEFAULT NULL,
  `asistencia_minima_pct` decimal(5,2) DEFAULT NULL CHECK (`asistencia_minima_pct` between 0 and 100),
  `criterio_asistencia` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `id` (`id`,`empresa_id`),
  UNIQUE KEY `cohorte_codigo_unique` (`codigo`),
  KEY `programa_id` (`programa_id`),
  KEY `empresa_id` (`empresa_id`),
  CONSTRAINT `cohorte_ibfk_1` FOREIGN KEY (`programa_id`) REFERENCES `programa` (`id`),
  CONSTRAINT `cohorte_ibfk_2` FOREIGN KEY (`empresa_id`) REFERENCES `empresa` (`id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`fecha_fin` >= `fecha_inicio`),
  CONSTRAINT `cohorte_estado` CHECK (`estado` in ('planificada','activa','finalizada','cancelada'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_bin */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50003 TRIGGER cohorte_bloquear_empresa BEFORE UPDATE ON cohorte
FOR EACH ROW
BEGIN
 IF NOT(NEW.empresa_id <=> OLD.empresa_id)
 AND EXISTS(SELECT 1 FROM inscripcion WHERE cohorte_id=OLD.id) THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='No cambiar la empresa de una cohorte con inscripciones';
 END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
DROP TABLE IF EXISTS `competencia`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `competencia` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `codigo` varchar(255) NOT NULL,
  `nombre` varchar(255) NOT NULL,
  `descripcion` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `codigo` (`codigo`),
  UNIQUE KEY `nombre` (`nombre`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `consentimiento`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `consentimiento` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `persona_id` bigint(20) NOT NULL,
  `finalidad` varchar(255) NOT NULL,
  `base_legal` varchar(30) NOT NULL DEFAULT 'consentimiento',
  `empresa_id` bigint(20) DEFAULT NULL,
  `version_texto` varchar(255) NOT NULL,
  `texto_aceptado` text NOT NULL,
  `otorgado_en` datetime(6) NOT NULL,
  `revocado_en` datetime(6) DEFAULT NULL,
  `medio` varchar(255) NOT NULL,
  `evidencia_referencia` varchar(2048) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `id` (`id`,`persona_id`),
  KEY `persona_id` (`persona_id`),
  KEY `consentimiento_empresa_index` (`empresa_id`),
  CONSTRAINT `consentimiento_empresa_fk` FOREIGN KEY (`empresa_id`) REFERENCES `empresa` (`id`),
  CONSTRAINT `consentimiento_ibfk_1` FOREIGN KEY (`persona_id`) REFERENCES `persona` (`id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`revocado_en` is null or `revocado_en` >= `otorgado_en`),
  CONSTRAINT `consentimiento_base_legal` CHECK (`base_legal` in ('consentimiento','encargo_empresa','ejecucion_contrato','obligacion_legal')),
  CONSTRAINT `consentimiento_encargo_empresa` CHECK (`base_legal` <> 'encargo_empresa' or `empresa_id` is not null)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `contacto_empresa`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `contacto_empresa` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `empresa_id` bigint(20) NOT NULL,
  `nombre` varchar(255) NOT NULL,
  `cargo` varchar(255) NOT NULL,
  `email` varchar(255) NOT NULL,
  `telefono` varchar(255) NOT NULL,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `usuario_id` bigint(20) DEFAULT NULL,
  `portal_invitado_en` datetime(6) DEFAULT NULL,
  `portal_activado_en` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `empresa_id` (`empresa_id`,`email`),
  UNIQUE KEY `id` (`id`,`empresa_id`),
  UNIQUE KEY `contacto_empresa_usuario_unique` (`usuario_id`),
  CONSTRAINT `contacto_empresa_ibfk_1` FOREIGN KEY (`empresa_id`) REFERENCES `empresa` (`id`),
  CONSTRAINT `contacto_empresa_usuario_fk` FOREIGN KEY (`usuario_id`) REFERENCES `usuario` (`id`),
  CONSTRAINT `contacto_empresa_portal` CHECK (`portal_activado_en` is null or `usuario_id` is not null and `portal_invitado_en` is not null)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `contacto_rol`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `contacto_rol` (
  `contacto_id` bigint(20) NOT NULL,
  `rol` varchar(255) NOT NULL CHECK (`rol` in ('decisor','rrhh','pagador','usuario_portal')),
  PRIMARY KEY (`contacto_id`,`rol`),
  CONSTRAINT `contacto_rol_ibfk_1` FOREIGN KEY (`contacto_id`) REFERENCES `contacto_empresa` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `contrato`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `contrato` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `empresa_id` bigint(20) NOT NULL,
  `programa_id` bigint(20) NOT NULL,
  `participantes` int(11) NOT NULL CHECK (`participantes` > 0),
  `valor` decimal(14,2) NOT NULL CHECK (`valor` >= 0),
  `moneda` char(3) NOT NULL DEFAULT 'CLP' CHECK (`moneda` regexp '^[A-Z]{3}$'),
  `etapa` varchar(255) NOT NULL CHECK (`etapa` in ('propuesta','negociacion','ganada','perdida')),
  `motivo_perdida` varchar(255) DEFAULT NULL,
  `vendedor_id` bigint(20) DEFAULT NULL,
  `fecha_propuesta` date NOT NULL DEFAULT curdate(),
  `fecha_cierre` date DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `empresa_id` (`empresa_id`),
  KEY `programa_id` (`programa_id`),
  KEY `vendedor_id` (`vendedor_id`),
  CONSTRAINT `contrato_ibfk_1` FOREIGN KEY (`empresa_id`) REFERENCES `empresa` (`id`),
  CONSTRAINT `contrato_ibfk_2` FOREIGN KEY (`programa_id`) REFERENCES `programa` (`id`),
  CONSTRAINT `contrato_ibfk_3` FOREIGN KEY (`vendedor_id`) REFERENCES `usuario` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `cuestionario`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `cuestionario` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `modulo_id` bigint(20) NOT NULL,
  `titulo` varchar(255) NOT NULL,
  `instrucciones` text DEFAULT NULL,
  `exigencia_pct` decimal(5,2) NOT NULL DEFAULT 60.00,
  `estado` varchar(20) NOT NULL DEFAULT 'borrador',
  `publicado_en` datetime(6) DEFAULT NULL,
  `creado_por` bigint(20) DEFAULT NULL,
  `creado_en` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  `actualizado_en` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `cuestionario_modulo_unique` (`modulo_id`),
  KEY `cuestionario_creado_por_fk` (`creado_por`),
  CONSTRAINT `cuestionario_creado_por_fk` FOREIGN KEY (`creado_por`) REFERENCES `usuario` (`id`) ON DELETE SET NULL,
  CONSTRAINT `cuestionario_modulo_fk` FOREIGN KEY (`modulo_id`) REFERENCES `modulo` (`id`),
  CONSTRAINT `cuestionario_estado` CHECK (`estado` in ('borrador','publicado')),
  CONSTRAINT `cuestionario_exigencia` CHECK (`exigencia_pct` > 0 and `exigencia_pct` < 100),
  CONSTRAINT `cuestionario_publicado` CHECK (`estado` = 'borrador' or `publicado_en` is not null)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `cuestionario_alternativa`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `cuestionario_alternativa` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `pregunta_id` bigint(20) NOT NULL,
  `orden` int(10) unsigned NOT NULL,
  `texto` varchar(500) NOT NULL,
  `es_correcta` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `cuestionario_alternativa_orden_index` (`pregunta_id`,`orden`),
  CONSTRAINT `cuestionario_alternativa_pregunta_fk` FOREIGN KEY (`pregunta_id`) REFERENCES `cuestionario_pregunta` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `cuestionario_intento`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `cuestionario_intento` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `cuestionario_id` bigint(20) NOT NULL,
  `persona_id` bigint(20) NOT NULL,
  `numero` tinyint(3) unsigned NOT NULL DEFAULT 1,
  `token_hash` char(64) NOT NULL,
  `vence_en` datetime(6) NOT NULL,
  `correo_enviado_en` datetime(6) DEFAULT NULL,
  `recordatorio_enviado_en` datetime(6) DEFAULT NULL,
  `iniciado_en` datetime(6) DEFAULT NULL,
  `respondido_en` datetime(6) DEFAULT NULL,
  `puntaje` smallint(5) unsigned DEFAULT NULL,
  `puntaje_total` smallint(5) unsigned DEFAULT NULL,
  `nota` decimal(2,1) DEFAULT NULL,
  `aprobado` tinyint(1) DEFAULT NULL,
  `habilitado_por` bigint(20) DEFAULT NULL,
  `creado_en` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  `actualizado_en` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `cuestionario_intento_token_unique` (`token_hash`),
  UNIQUE KEY `cuestionario_intento_numero_unique` (`cuestionario_id`,`persona_id`,`numero`),
  KEY `cuestionario_intento_persona_index` (`persona_id`),
  KEY `cuestionario_intento_habilitado_por_fk` (`habilitado_por`),
  CONSTRAINT `cuestionario_intento_cuestionario_fk` FOREIGN KEY (`cuestionario_id`) REFERENCES `cuestionario` (`id`),
  CONSTRAINT `cuestionario_intento_habilitado_por_fk` FOREIGN KEY (`habilitado_por`) REFERENCES `usuario` (`id`) ON DELETE SET NULL,
  CONSTRAINT `cuestionario_intento_persona_fk` FOREIGN KEY (`persona_id`) REFERENCES `persona` (`id`),
  CONSTRAINT `cuestionario_intento_numero` CHECK (`numero` >= 1),
  CONSTRAINT `cuestionario_intento_nota` CHECK (`nota` is null or `nota` between 1 and 7),
  CONSTRAINT `cuestionario_intento_resultado` CHECK (`respondido_en` is null and `nota` is null and `aprobado` is null and `puntaje` is null or `respondido_en` is not null and `nota` is not null and `aprobado` is not null and `puntaje` is not null and `puntaje_total` is not null)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `cuestionario_pregunta`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `cuestionario_pregunta` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `cuestionario_id` bigint(20) NOT NULL,
  `orden` int(10) unsigned NOT NULL,
  `tipo` varchar(30) NOT NULL,
  `enunciado` text NOT NULL,
  `puntaje` tinyint(3) unsigned NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `cuestionario_pregunta_orden_index` (`cuestionario_id`,`orden`),
  CONSTRAINT `cuestionario_pregunta_cuestionario_fk` FOREIGN KEY (`cuestionario_id`) REFERENCES `cuestionario` (`id`) ON DELETE CASCADE,
  CONSTRAINT `cuestionario_pregunta_tipo` CHECK (`tipo` in ('alternativa_unica','verdadero_falso')),
  CONSTRAINT `cuestionario_pregunta_puntaje` CHECK (`puntaje` between 1 and 10)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `cuestionario_respuesta`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `cuestionario_respuesta` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `intento_id` bigint(20) NOT NULL,
  `pregunta_id` bigint(20) NOT NULL,
  `alternativa_id` bigint(20) NOT NULL,
  `es_correcta` tinyint(1) NOT NULL,
  `respondido_en` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `cuestionario_respuesta_pregunta_unique` (`intento_id`,`pregunta_id`),
  KEY `cuestionario_respuesta_pregunta_fk` (`pregunta_id`),
  KEY `cuestionario_respuesta_alternativa_fk` (`alternativa_id`),
  CONSTRAINT `cuestionario_respuesta_alternativa_fk` FOREIGN KEY (`alternativa_id`) REFERENCES `cuestionario_alternativa` (`id`),
  CONSTRAINT `cuestionario_respuesta_intento_fk` FOREIGN KEY (`intento_id`) REFERENCES `cuestionario_intento` (`id`) ON DELETE CASCADE,
  CONSTRAINT `cuestionario_respuesta_pregunta_fk` FOREIGN KEY (`pregunta_id`) REFERENCES `cuestionario_pregunta` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `cupo_contrato`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `cupo_contrato` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `contrato_id` bigint(20) NOT NULL,
  `empresa_id` bigint(20) NOT NULL,
  `programa_id` bigint(20) NOT NULL,
  `cohorte_id` bigint(20) DEFAULT NULL,
  `total` int(10) unsigned NOT NULL,
  `vigencia_desde` date NOT NULL,
  `vigencia_hasta` date DEFAULT NULL,
  `estado` varchar(20) NOT NULL DEFAULT 'vigente',
  `motivo_estado` text DEFAULT NULL,
  `creado_por` bigint(20) DEFAULT NULL,
  `creado_en` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  `actualizado_en` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `cupo_contrato_contrato_unique` (`contrato_id`),
  KEY `cupo_contrato_empresa_estado_index` (`empresa_id`,`estado`),
  KEY `cupo_contrato_programa_fk` (`programa_id`),
  KEY `cupo_contrato_cohorte_fk` (`cohorte_id`),
  KEY `cupo_contrato_creado_por_fk` (`creado_por`),
  CONSTRAINT `cupo_contrato_cohorte_fk` FOREIGN KEY (`cohorte_id`) REFERENCES `cohorte` (`id`),
  CONSTRAINT `cupo_contrato_contrato_fk` FOREIGN KEY (`contrato_id`) REFERENCES `contrato` (`id`),
  CONSTRAINT `cupo_contrato_creado_por_fk` FOREIGN KEY (`creado_por`) REFERENCES `usuario` (`id`) ON DELETE SET NULL,
  CONSTRAINT `cupo_contrato_empresa_fk` FOREIGN KEY (`empresa_id`) REFERENCES `empresa` (`id`),
  CONSTRAINT `cupo_contrato_programa_fk` FOREIGN KEY (`programa_id`) REFERENCES `programa` (`id`),
  CONSTRAINT `cupo_contrato_total` CHECK (`total` > 0),
  CONSTRAINT `cupo_contrato_estado` CHECK (`estado` in ('vigente','suspendido','cerrado')),
  CONSTRAINT `cupo_contrato_vigencia` CHECK (`vigencia_hasta` is null or `vigencia_hasta` >= `vigencia_desde`),
  CONSTRAINT `cupo_contrato_motivo` CHECK (`estado` = 'vigente' or `motivo_estado` is not null)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `diagnostico_habilidades`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `diagnostico_habilidades` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `inscripcion_id` bigint(20) NOT NULL,
  `competencia_id` bigint(20) NOT NULL,
  `fecha` date NOT NULL,
  `escala_min` decimal(10,2) NOT NULL,
  `escala_max` decimal(10,2) NOT NULL,
  `nivel_inicial` decimal(10,2) NOT NULL,
  `nivel_objetivo` decimal(10,2) NOT NULL,
  `brecha` decimal(10,2) GENERATED ALWAYS AS (`nivel_objetivo` - `nivel_inicial`) STORED,
  PRIMARY KEY (`id`),
  KEY `inscripcion_id` (`inscripcion_id`),
  KEY `competencia_id` (`competencia_id`),
  CONSTRAINT `diagnostico_habilidades_ibfk_1` FOREIGN KEY (`inscripcion_id`) REFERENCES `inscripcion` (`id`),
  CONSTRAINT `diagnostico_habilidades_ibfk_2` FOREIGN KEY (`competencia_id`) REFERENCES `competencia` (`id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`escala_max` > `escala_min`),
  CONSTRAINT `CONSTRAINT_2` CHECK (`nivel_inicial` between `escala_min` and `escala_max`),
  CONSTRAINT `CONSTRAINT_3` CHECK (`nivel_objetivo` between `escala_min` and `escala_max`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `documento_tributario`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `documento_tributario` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `venta_id` bigint(20) NOT NULL,
  `tipo` varchar(255) NOT NULL CHECK (`tipo` in ('boleta','factura','nota_credito')),
  `folio` varchar(255) NOT NULL,
  `fecha` date NOT NULL,
  `url` varchar(2048) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `tipo` (`tipo`,`folio`),
  KEY `venta_id` (`venta_id`),
  CONSTRAINT `documento_tributario_ibfk_1` FOREIGN KEY (`venta_id`) REFERENCES `venta` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ec_correo_excluido`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `ec_correo_excluido` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `correo_hash` char(64) NOT NULL,
  `motivo` varchar(40) NOT NULL DEFAULT 'anonimizacion',
  `persona_id` bigint(20) DEFAULT NULL,
  `creado_en` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `ec_correo_excluido_hash_unique` (`correo_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ec_empresa_planilla`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `ec_empresa_planilla` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `clave` varchar(255) NOT NULL,
  `empresa_id` bigint(20) NOT NULL,
  `creado_en` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  `actualizado_en` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `ec_empresa_planilla_clave_unique` (`clave`),
  KEY `ec_empresa_planilla_empresa_index` (`empresa_id`),
  CONSTRAINT `ec_empresa_planilla_empresa_fk` FOREIGN KEY (`empresa_id`) REFERENCES `empresa` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ec_resultado_liderazgo`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `ec_resultado_liderazgo` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `id_externo` varchar(40) NOT NULL,
  `persona_id` bigint(20) DEFAULT NULL,
  `correo` varchar(255) NOT NULL,
  `cargo` varchar(255) DEFAULT NULL,
  `empresa_texto` varchar(255) DEFAULT NULL,
  `fecha` datetime DEFAULT NULL,
  `validacion` varchar(40) DEFAULT NULL,
  `entrega` varchar(80) DEFAULT NULL,
  `dimensiones` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`dimensiones`)),
  `sincronizado_en` datetime(6) NOT NULL,
  `retirado_en` datetime(6) DEFAULT NULL,
  `creado_en` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  `actualizado_en` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `ec_resultado_liderazgo_id_externo_unique` (`id_externo`),
  KEY `ec_resultado_liderazgo_persona_index` (`persona_id`),
  KEY `ec_resultado_liderazgo_correo_index` (`correo`),
  CONSTRAINT `ec_resultado_liderazgo_persona_fk` FOREIGN KEY (`persona_id`) REFERENCES `persona` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ec_resultado_quiz`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `ec_resultado_quiz` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `id_externo` varchar(40) NOT NULL,
  `persona_id` bigint(20) DEFAULT NULL,
  `correo` varchar(255) NOT NULL,
  `empresa_texto` varchar(255) DEFAULT NULL,
  `modulo` varchar(120) NOT NULL,
  `medicion` varchar(20) DEFAULT NULL,
  `fecha` datetime DEFAULT NULL,
  `puntaje` decimal(5,2) DEFAULT NULL,
  `nivel` varchar(80) DEFAULT NULL,
  `validacion` varchar(40) DEFAULT NULL,
  `entrega` varchar(80) DEFAULT NULL,
  `dimensiones` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`dimensiones`)),
  `sincronizado_en` datetime(6) NOT NULL,
  `retirado_en` datetime(6) DEFAULT NULL,
  `creado_en` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  `actualizado_en` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `ec_resultado_quiz_id_externo_unique` (`id_externo`),
  KEY `ec_resultado_quiz_persona_index` (`persona_id`),
  KEY `ec_resultado_quiz_correo_index` (`correo`),
  CONSTRAINT `ec_resultado_quiz_persona_fk` FOREIGN KEY (`persona_id`) REFERENCES `persona` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `ec_sincronizacion`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `ec_sincronizacion` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `iniciada_en` datetime(6) NOT NULL,
  `terminada_en` datetime(6) DEFAULT NULL,
  `estado` varchar(20) NOT NULL,
  `origen` varchar(20) NOT NULL DEFAULT 'programada',
  `quizzes` int(10) unsigned NOT NULL DEFAULT 0,
  `liderazgo` int(10) unsigned NOT NULL DEFAULT 0,
  `nuevos` int(10) unsigned NOT NULL DEFAULT 0,
  `actualizados` int(10) unsigned NOT NULL DEFAULT 0,
  `retirados` int(10) unsigned NOT NULL DEFAULT 0,
  `sin_vincular` int(10) unsigned NOT NULL DEFAULT 0,
  `excluidos` int(10) unsigned NOT NULL DEFAULT 0,
  `excluidos_ids` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`excluidos_ids`)),
  `dimensiones_liderazgo` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`dimensiones_liderazgo`)),
  `error` varchar(500) DEFAULT NULL,
  `generado_en_origen` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `ec_sincronizacion_iniciada_index` (`iniciada_en`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `empresa`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `empresa` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `rut` varchar(255) NOT NULL CHECK (`rut` regexp '^[0-9]{7,8}-[0-9K]$'),
  `razon_social` varchar(255) NOT NULL CHECK (trim(`razon_social`) <> ''),
  `nombre_fantasia` varchar(255) DEFAULT NULL,
  `rubro_id` bigint(20) NOT NULL,
  `tamano` varchar(255) NOT NULL CHECK (`tamano` in ('1-49','50-199','200-999','1000+')),
  `region` varchar(255) NOT NULL,
  `ciudad` varchar(255) NOT NULL,
  `estado` varchar(255) NOT NULL DEFAULT 'prospecto' CHECK (`estado` in ('prospecto','cliente_activo','ex_cliente')),
  `origen` varchar(255) DEFAULT NULL,
  `usa_franquicia_sence` tinyint(1) NOT NULL DEFAULT 0,
  `objetivos_y_dolores` text DEFAULT NULL,
  `etiquetas` longtext DEFAULT NULL CHECK (json_valid(`etiquetas`)),
  `fecha_alta` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  `id_systeme_subcuenta` varchar(255) DEFAULT NULL,
  `systeme_tag_id` varchar(64) DEFAULT NULL,
  `systeme_tag_nombre` varchar(255) DEFAULT NULL,
  `systeme_vinculada_en` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `rut` (`rut`),
  UNIQUE KEY `id_systeme_subcuenta` (`id_systeme_subcuenta`),
  UNIQUE KEY `empresa_systeme_tag_id_unique` (`systeme_tag_id`),
  KEY `rubro_id` (`rubro_id`),
  CONSTRAINT `empresa_ibfk_1` FOREIGN KEY (`rubro_id`) REFERENCES `rubro` (`id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`etiquetas` is null or json_type(`etiquetas`) = 'ARRAY')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_bin */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50003 TRIGGER empresa_rut_insert BEFORE INSERT ON empresa
FOR EACH ROW
BEGIN
 DECLARE v_cuerpo VARCHAR(8);
 DECLARE v_dv CHAR(1);
 DECLARE v_esperado CHAR(1);
 DECLARE v_suma INT DEFAULT 0;
 DECLARE v_factor INT DEFAULT 2;
 DECLARE v_i INT;
 DECLARE v_resto INT;
 IF TRUE THEN
  IF NEW.rut NOT REGEXP '^[0-9]{7,8}-[0-9K]$' THEN
   SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='RUT invalido: usar sin puntos, con guion y K mayuscula';
  END IF;
  SET v_cuerpo=SUBSTRING_INDEX(NEW.rut,'-',1);
  SET v_dv=SUBSTRING_INDEX(NEW.rut,'-',-1);
  IF CAST(v_cuerpo AS UNSIGNED)=0 THEN
   SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='RUT invalido: cuerpo cero';
  END IF;
  SET v_i=CHAR_LENGTH(v_cuerpo);
  WHILE v_i>0 DO
   SET v_suma=v_suma + CAST(SUBSTRING(v_cuerpo,v_i,1) AS UNSIGNED)*v_factor;
   SET v_factor=IF(v_factor=7,2,v_factor+1);
   SET v_i=v_i-1;
  END WHILE;
  SET v_resto=11-MOD(v_suma,11);
  SET v_esperado=CASE WHEN v_resto=11 THEN '0' WHEN v_resto=10 THEN 'K' ELSE CAST(v_resto AS CHAR) END;
  IF v_dv<>v_esperado THEN
   SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Digito verificador del RUT incorrecto';
  END IF;
 END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_bin */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50003 TRIGGER empresa_rut_update BEFORE UPDATE ON empresa
FOR EACH ROW
BEGIN
 DECLARE v_cuerpo VARCHAR(8);
 DECLARE v_dv CHAR(1);
 DECLARE v_esperado CHAR(1);
 DECLARE v_suma INT DEFAULT 0;
 DECLARE v_factor INT DEFAULT 2;
 DECLARE v_i INT;
 DECLARE v_resto INT;
 IF TRUE THEN
  IF NEW.rut NOT REGEXP '^[0-9]{7,8}-[0-9K]$' THEN
   SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='RUT invalido: usar sin puntos, con guion y K mayuscula';
  END IF;
  SET v_cuerpo=SUBSTRING_INDEX(NEW.rut,'-',1);
  SET v_dv=SUBSTRING_INDEX(NEW.rut,'-',-1);
  IF CAST(v_cuerpo AS UNSIGNED)=0 THEN
   SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='RUT invalido: cuerpo cero';
  END IF;
  SET v_i=CHAR_LENGTH(v_cuerpo);
  WHILE v_i>0 DO
   SET v_suma=v_suma + CAST(SUBSTRING(v_cuerpo,v_i,1) AS UNSIGNED)*v_factor;
   SET v_factor=IF(v_factor=7,2,v_factor+1);
   SET v_i=v_i-1;
  END WHILE;
  SET v_resto=11-MOD(v_suma,11);
  SET v_esperado=CASE WHEN v_resto=11 THEN '0' WHEN v_resto=10 THEN 'K' ELSE CAST(v_resto AS CHAR) END;
  IF v_dv<>v_esperado THEN
   SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Digito verificador del RUT incorrecto';
  END IF;
 END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
DROP TABLE IF EXISTS `evento_integracion`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `evento_integracion` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `proveedor` varchar(255) NOT NULL DEFAULT 'systeme',
  `clave_idempotencia` varchar(255) NOT NULL,
  `tipo` varchar(255) NOT NULL,
  `payload` longtext NOT NULL CHECK (json_valid(`payload`)),
  `recibido_en` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  `procesado_en` datetime(6) DEFAULT NULL,
  `intentos` int(11) NOT NULL DEFAULT 0 CHECK (`intentos` >= 0),
  `error` text DEFAULT NULL,
  `estado` varchar(255) NOT NULL DEFAULT 'pendiente' CHECK (`estado` in ('pendiente','procesado','error')),
  PRIMARY KEY (`id`),
  UNIQUE KEY `proveedor` (`proveedor`,`clave_idempotencia`),
  KEY `evento_integracion_pendiente` (`estado`,`recibido_en`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `facilitador`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `facilitador` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `persona_id` bigint(20) NOT NULL,
  `tipo` varchar(255) NOT NULL CHECK (`tipo` in ('interno','externo')),
  `especialidad` varchar(255) DEFAULT NULL,
  `certificaciones` longtext DEFAULT NULL CHECK (json_valid(`certificaciones`)),
  `tarifa` decimal(14,2) DEFAULT NULL CHECK (`tarifa` >= 0),
  `moneda` char(3) DEFAULT NULL CHECK (`moneda` regexp '^[A-Z]{3}$'),
  `unidad_tarifa` varchar(255) DEFAULT NULL,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `persona_id` (`persona_id`),
  CONSTRAINT `facilitador_ibfk_1` FOREIGN KEY (`persona_id`) REFERENCES `persona` (`id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`certificaciones` is null or json_type(`certificaciones`) = 'ARRAY')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `facilitador_cohorte`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `facilitador_cohorte` (
  `facilitador_id` bigint(20) NOT NULL,
  `cohorte_id` bigint(20) NOT NULL,
  `rol` varchar(255) NOT NULL CHECK (`rol` in ('relator','coach','mentor','tutor')),
  PRIMARY KEY (`facilitador_id`,`cohorte_id`),
  KEY `cohorte_id` (`cohorte_id`),
  CONSTRAINT `facilitador_cohorte_ibfk_1` FOREIGN KEY (`facilitador_id`) REFERENCES `facilitador` (`id`),
  CONSTRAINT `facilitador_cohorte_ibfk_2` FOREIGN KEY (`cohorte_id`) REFERENCES `cohorte` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `failed_jobs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `failed_jobs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `uuid` varchar(255) NOT NULL,
  `connection` text NOT NULL,
  `queue` text NOT NULL,
  `payload` longtext NOT NULL,
  `exception` longtext NOT NULL,
  `failed_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `failed_jobs_uuid_unique` (`uuid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `historial_laboral`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `historial_laboral` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `persona_id` bigint(20) NOT NULL,
  `empresa_id` bigint(20) NOT NULL,
  `cargo` varchar(255) NOT NULL,
  `area` varchar(255) NOT NULL,
  `nivel_jerarquico` varchar(255) NOT NULL CHECK (`nivel_jerarquico` in ('operativo','supervisor','jefatura','subgerencia','gerencia')),
  `personas_a_cargo` int(11) NOT NULL CHECK (`personas_a_cargo` >= 0),
  `jefe_directo_id` bigint(20) DEFAULT NULL,
  `centro_costo` varchar(255) DEFAULT NULL,
  `fecha_inicio` date NOT NULL,
  `fecha_fin` date DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `id` (`id`,`persona_id`,`empresa_id`),
  KEY `persona_id` (`persona_id`),
  KEY `empresa_id` (`empresa_id`),
  KEY `jefe_directo_id` (`jefe_directo_id`),
  CONSTRAINT `historial_laboral_ibfk_1` FOREIGN KEY (`persona_id`) REFERENCES `persona` (`id`),
  CONSTRAINT `historial_laboral_ibfk_2` FOREIGN KEY (`empresa_id`) REFERENCES `empresa` (`id`),
  CONSTRAINT `historial_laboral_ibfk_3` FOREIGN KEY (`jefe_directo_id`) REFERENCES `persona` (`id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`fecha_fin` is null or `fecha_fin` >= `fecha_inicio`),
  CONSTRAINT `CONSTRAINT_2` CHECK (`jefe_directo_id` is null or `jefe_directo_id` <> `persona_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `inscripcion`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `inscripcion` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `persona_id` bigint(20) NOT NULL,
  `cohorte_id` bigint(20) NOT NULL,
  `empresa_id` bigint(20) DEFAULT NULL,
  `historial_laboral_id` bigint(20) DEFAULT NULL,
  `fecha` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  `via` varchar(255) NOT NULL CHECK (`via` in ('pago_individual','nomina_empresa','beca')),
  `financiamiento` varchar(255) NOT NULL CHECK (`financiamiento` in ('particular','empresa','sence')),
  `estado` varchar(255) NOT NULL DEFAULT 'inscrito' CHECK (`estado` in ('inscrito','activo','aprobado','reprobado','retirado')),
  `avance_pct` decimal(5,2) DEFAULT NULL CHECK (`avance_pct` between 0 and 100),
  `nota_final` decimal(3,2) DEFAULT NULL CHECK (`nota_final` between 1 and 7),
  `fecha_termino` date DEFAULT NULL,
  `prioridad` varchar(255) NOT NULL DEFAULT 'recomendada' CHECK (`prioridad` in ('obligatoria','recomendada')),
  `plazo` date DEFAULT NULL,
  `tiempo_dedicado_min` int(11) NOT NULL DEFAULT 0 CHECK (`tiempo_dedicado_min` >= 0),
  `ultimo_ingreso` datetime(6) DEFAULT NULL,
  `ultimo_avance_en` datetime(6) DEFAULT NULL,
  `id_systeme_inscripcion` varchar(255) DEFAULT NULL,
  `consentimiento_id` bigint(20) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `persona_id` (`persona_id`,`cohorte_id`),
  UNIQUE KEY `id` (`id`,`cohorte_id`),
  UNIQUE KEY `id_systeme_inscripcion` (`id_systeme_inscripcion`),
  KEY `historial_laboral_id` (`historial_laboral_id`,`persona_id`,`empresa_id`),
  KEY `cohorte_id` (`cohorte_id`),
  KEY `empresa_id` (`empresa_id`),
  KEY `inscripcion_consentimiento_persona_fk` (`consentimiento_id`,`persona_id`),
  CONSTRAINT `inscripcion_consentimiento_persona_fk` FOREIGN KEY (`consentimiento_id`, `persona_id`) REFERENCES `consentimiento` (`id`, `persona_id`),
  CONSTRAINT `inscripcion_ibfk_1` FOREIGN KEY (`historial_laboral_id`, `persona_id`, `empresa_id`) REFERENCES `historial_laboral` (`id`, `persona_id`, `empresa_id`),
  CONSTRAINT `inscripcion_ibfk_2` FOREIGN KEY (`persona_id`) REFERENCES `persona` (`id`),
  CONSTRAINT `inscripcion_ibfk_3` FOREIGN KEY (`cohorte_id`) REFERENCES `cohorte` (`id`),
  CONSTRAINT `inscripcion_ibfk_4` FOREIGN KEY (`empresa_id`) REFERENCES `empresa` (`id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`historial_laboral_id` is null or `empresa_id` is not null),
  CONSTRAINT `CONSTRAINT_2` CHECK (`financiamiento` not in ('empresa','sence') or `empresa_id` is not null)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_bin */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50003 TRIGGER inscripcion_empresa_insert BEFORE INSERT ON inscripcion
FOR EACH ROW
BEGIN
 DECLARE v_empresa BIGINT;
 SELECT empresa_id INTO v_empresa FROM cohorte WHERE id=NEW.cohorte_id LOCK IN SHARE MODE;
 IF v_empresa IS NOT NULL AND NOT(NEW.empresa_id <=> v_empresa) THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='La empresa de la inscripcion no coincide con la cohorte';
 END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_bin */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50003 TRIGGER inscripcion_empresa_update BEFORE UPDATE ON inscripcion
FOR EACH ROW
BEGIN
 DECLARE v_empresa BIGINT;
 SELECT empresa_id INTO v_empresa FROM cohorte WHERE id=NEW.cohorte_id LOCK IN SHARE MODE;
 IF v_empresa IS NOT NULL AND NOT(NEW.empresa_id <=> v_empresa) THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='La empresa de la inscripcion no coincide con la cohorte';
 END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
DROP TABLE IF EXISTS `inscripcion_systeme`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `inscripcion_systeme` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `id_systeme_inscripcion` varchar(255) NOT NULL,
  `id_systeme_curso` varchar(255) NOT NULL,
  `curso_nombre_systeme` varchar(255) DEFAULT NULL,
  `id_systeme_contacto` varchar(255) NOT NULL,
  `email_contacto` varchar(255) NOT NULL,
  `contacto_registrado_en` datetime DEFAULT NULL,
  `access_type` varchar(60) NOT NULL,
  `systeme_activo` tinyint(1) NOT NULL,
  `programa_id` bigint(20) DEFAULT NULL,
  `persona_id` bigint(20) DEFAULT NULL,
  `inscripcion_id` bigint(20) DEFAULT NULL,
  `vinculacion_estado` varchar(30) NOT NULL,
  `persona_vinculacion_via` varchar(30) DEFAULT NULL,
  `vinculacion_motivo_codigo` varchar(60) DEFAULT NULL,
  `vinculacion_motivo` varchar(500) DEFAULT NULL,
  `fecha_matricula` datetime DEFAULT NULL,
  `primera_sincronizacion_en` datetime NOT NULL,
  `sincronizado_en` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `inscripcion_systeme_id_systeme_inscripcion_unique` (`id_systeme_inscripcion`),
  KEY `inscripcion_systeme_id_systeme_curso_index` (`id_systeme_curso`),
  KEY `inscripcion_systeme_id_systeme_contacto_index` (`id_systeme_contacto`),
  KEY `inscripcion_systeme_email_contacto_index` (`email_contacto`),
  KEY `inscripcion_systeme_programa_id_index` (`programa_id`),
  KEY `inscripcion_systeme_persona_id_index` (`persona_id`),
  KEY `inscripcion_systeme_inscripcion_id_index` (`inscripcion_id`),
  KEY `inscripcion_systeme_vinculacion_estado_index` (`vinculacion_estado`),
  KEY `inscripcion_systeme_vinculacion_motivo_codigo_index` (`vinculacion_motivo_codigo`),
  KEY `inscripcion_systeme_sincronizado_en_index` (`sincronizado_en`),
  CONSTRAINT `inscripcion_systeme_inscripcion_id_foreign` FOREIGN KEY (`inscripcion_id`) REFERENCES `inscripcion` (`id`) ON DELETE SET NULL,
  CONSTRAINT `inscripcion_systeme_persona_id_foreign` FOREIGN KEY (`persona_id`) REFERENCES `persona` (`id`) ON DELETE SET NULL,
  CONSTRAINT `inscripcion_systeme_programa_id_foreign` FOREIGN KEY (`programa_id`) REFERENCES `programa` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `instrumento`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `instrumento` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `cohorte_id` bigint(20) NOT NULL,
  `nombre` varchar(255) NOT NULL,
  `tipo` varchar(255) NOT NULL CHECK (`tipo` in ('diagnostico_inicial','quiz','trabajo_practico','evaluacion_final','360','satisfaccion','nps')),
  `competencia_id` bigint(20) DEFAULT NULL,
  `escala_min` decimal(10,2) NOT NULL,
  `escala_max` decimal(10,2) NOT NULL,
  `ponderacion_pct` decimal(5,2) DEFAULT NULL CHECK (`ponderacion_pct` between 0 and 100),
  PRIMARY KEY (`id`),
  UNIQUE KEY `id` (`id`,`cohorte_id`),
  KEY `cohorte_id` (`cohorte_id`),
  KEY `competencia_id` (`competencia_id`),
  CONSTRAINT `instrumento_ibfk_1` FOREIGN KEY (`cohorte_id`) REFERENCES `cohorte` (`id`),
  CONSTRAINT `instrumento_ibfk_2` FOREIGN KEY (`competencia_id`) REFERENCES `competencia` (`id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`escala_max` > `escala_min`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `interaccion_marketing`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `interaccion_marketing` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `persona_id` bigint(20) NOT NULL,
  `fuente` varchar(255) NOT NULL,
  `campana` varchar(255) DEFAULT NULL,
  `utm_source` varchar(255) DEFAULT NULL,
  `utm_medium` varchar(255) DEFAULT NULL,
  `utm_campaign` varchar(255) DEFAULT NULL,
  `utm_term` varchar(255) DEFAULT NULL,
  `utm_content` varchar(255) DEFAULT NULL,
  `evento` varchar(255) NOT NULL,
  `etapa_embudo` varchar(255) DEFAULT NULL,
  `puntaje_lead` decimal(10,2) DEFAULT NULL,
  `fecha` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  `id_systeme_evento` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `id_systeme_evento` (`id_systeme_evento`),
  KEY `persona_id` (`persona_id`),
  KEY `marketing_fecha` (`fecha`),
  CONSTRAINT `interaccion_marketing_ibfk_1` FOREIGN KEY (`persona_id`) REFERENCES `persona` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `job_batches`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `job_batches` (
  `id` varchar(255) NOT NULL,
  `name` varchar(255) NOT NULL,
  `total_jobs` int(11) NOT NULL,
  `pending_jobs` int(11) NOT NULL,
  `failed_jobs` int(11) NOT NULL,
  `failed_job_ids` longtext NOT NULL,
  `options` mediumtext DEFAULT NULL,
  `cancelled_at` int(11) DEFAULT NULL,
  `created_at` int(11) NOT NULL,
  `finished_at` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `jobs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `jobs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `queue` varchar(255) NOT NULL,
  `payload` longtext NOT NULL,
  `attempts` tinyint(3) unsigned NOT NULL,
  `reserved_at` int(10) unsigned DEFAULT NULL,
  `available_at` int(10) unsigned NOT NULL,
  `created_at` int(10) unsigned NOT NULL,
  PRIMARY KEY (`id`),
  KEY `jobs_queue_index` (`queue`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `kpi_empresa`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `kpi_empresa` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `empresa_id` bigint(20) NOT NULL,
  `cohorte_id` bigint(20) DEFAULT NULL,
  `indicador` varchar(255) NOT NULL,
  `unidad` varchar(255) NOT NULL,
  `valor_antes` decimal(18,4) NOT NULL,
  `fecha_antes` date NOT NULL,
  `valor_despues` decimal(18,4) DEFAULT NULL,
  `fecha_despues` date DEFAULT NULL,
  `beneficio_monetario` decimal(18,2) DEFAULT NULL,
  `costo_intervencion` decimal(18,2) DEFAULT NULL CHECK (`costo_intervencion` > 0),
  `moneda` char(3) DEFAULT NULL CHECK (`moneda` regexp '^[A-Z]{3}$'),
  `metodologia` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `empresa_id` (`empresa_id`),
  KEY `cohorte_id` (`cohorte_id`),
  CONSTRAINT `kpi_empresa_ibfk_1` FOREIGN KEY (`empresa_id`) REFERENCES `empresa` (`id`),
  CONSTRAINT `kpi_empresa_ibfk_2` FOREIGN KEY (`cohorte_id`) REFERENCES `cohorte` (`id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`fecha_despues` is null or `fecha_despues` >= `fecha_antes`),
  CONSTRAINT `CONSTRAINT_2` CHECK (`valor_despues` is null = (`fecha_despues` is null))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `leccion`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `leccion` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `modulo_id` bigint(20) NOT NULL,
  `titulo` varchar(255) NOT NULL,
  `orden` int(11) NOT NULL CHECK (`orden` > 0),
  `duracion_min` int(11) DEFAULT NULL CHECK (`duracion_min` >= 0),
  `competencia_id` bigint(20) DEFAULT NULL,
  `id_systeme_leccion` varchar(255) DEFAULT NULL,
  `systeme_activo` tinyint(1) DEFAULT NULL,
  `systeme_presente` tinyint(1) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `modulo_id` (`modulo_id`,`orden`),
  UNIQUE KEY `id_systeme_leccion` (`id_systeme_leccion`),
  KEY `competencia_id` (`competencia_id`),
  CONSTRAINT `leccion_ibfk_1` FOREIGN KEY (`modulo_id`) REFERENCES `modulo` (`id`),
  CONSTRAINT `leccion_ibfk_2` FOREIGN KEY (`competencia_id`) REFERENCES `competencia` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `licencia`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `licencia` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `cupo_contrato_id` bigint(20) NOT NULL,
  `persona_id` bigint(20) NOT NULL,
  `inscripcion_id` bigint(20) DEFAULT NULL,
  `estado` varchar(20) NOT NULL DEFAULT 'activa',
  `id_systeme_inscripcion` varchar(64) DEFAULT NULL,
  `habilitada_en` datetime(6) NOT NULL,
  `suspendida_en` datetime(6) DEFAULT NULL,
  `revocada_en` datetime(6) DEFAULT NULL,
  `motivo` text DEFAULT NULL,
  `responsable_id` bigint(20) DEFAULT NULL,
  `creada_en` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  `actualizada_en` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `licencia_cupo_persona_unique` (`cupo_contrato_id`,`persona_id`),
  UNIQUE KEY `licencia_inscripcion_unique` (`inscripcion_id`),
  KEY `licencia_cupo_estado_index` (`cupo_contrato_id`,`estado`),
  KEY `licencia_persona_index` (`persona_id`),
  KEY `licencia_responsable_fk` (`responsable_id`),
  CONSTRAINT `licencia_cupo_fk` FOREIGN KEY (`cupo_contrato_id`) REFERENCES `cupo_contrato` (`id`),
  CONSTRAINT `licencia_inscripcion_fk` FOREIGN KEY (`inscripcion_id`) REFERENCES `inscripcion` (`id`),
  CONSTRAINT `licencia_persona_fk` FOREIGN KEY (`persona_id`) REFERENCES `persona` (`id`),
  CONSTRAINT `licencia_responsable_fk` FOREIGN KEY (`responsable_id`) REFERENCES `usuario` (`id`) ON DELETE SET NULL,
  CONSTRAINT `licencia_estado` CHECK (`estado` in ('activa','suspendida','revocada')),
  CONSTRAINT `licencia_suspendida` CHECK (`estado` <> 'suspendida' or `suspendida_en` is not null),
  CONSTRAINT `licencia_revocada` CHECK (`estado` <> 'revocada' or `revocada_en` is not null),
  CONSTRAINT `licencia_motivo` CHECK (`estado` = 'activa' or `motivo` is not null)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `licencia_movimiento`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `licencia_movimiento` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `licencia_id` bigint(20) NOT NULL,
  `accion` varchar(20) NOT NULL,
  `estado_anterior` varchar(20) DEFAULT NULL,
  `estado_nuevo` varchar(20) NOT NULL,
  `motivo` text DEFAULT NULL,
  `responsable_id` bigint(20) DEFAULT NULL,
  `operacion_systeme_id` bigint(20) DEFAULT NULL,
  `ocurrido_en` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  PRIMARY KEY (`id`),
  KEY `licencia_movimiento_licencia_index` (`licencia_id`,`ocurrido_en`),
  KEY `licencia_movimiento_responsable_fk` (`responsable_id`),
  KEY `licencia_movimiento_operacion_fk` (`operacion_systeme_id`),
  CONSTRAINT `licencia_movimiento_licencia_fk` FOREIGN KEY (`licencia_id`) REFERENCES `licencia` (`id`),
  CONSTRAINT `licencia_movimiento_operacion_fk` FOREIGN KEY (`operacion_systeme_id`) REFERENCES `operacion_systeme` (`id`) ON DELETE SET NULL,
  CONSTRAINT `licencia_movimiento_responsable_fk` FOREIGN KEY (`responsable_id`) REFERENCES `usuario` (`id`) ON DELETE SET NULL,
  CONSTRAINT `licencia_movimiento_accion` CHECK (`accion` in ('habilitar','suspender','revocar','reactivar')),
  CONSTRAINT `licencia_movimiento_estados` CHECK (`estado_nuevo` in ('activa','suspendida','revocada') and (`estado_anterior` is null or `estado_anterior` in ('activa','suspendida','revocada'))),
  CONSTRAINT `licencia_movimiento_motivo` CHECK (`accion` in ('habilitar','reactivar') or `motivo` is not null)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `migrations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `migrations` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `migration` varchar(255) NOT NULL,
  `batch` int(11) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `modulo`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `modulo` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `programa_id` bigint(20) NOT NULL,
  `titulo` varchar(255) NOT NULL,
  `orden` int(11) NOT NULL CHECK (`orden` > 0),
  `id_systeme_modulo` varchar(255) DEFAULT NULL,
  `systeme_presente` tinyint(1) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `programa_id` (`programa_id`,`orden`),
  UNIQUE KEY `id_systeme_modulo` (`id_systeme_modulo`),
  CONSTRAINT `modulo_ibfk_1` FOREIGN KEY (`programa_id`) REFERENCES `programa` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `modulo_completado`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `modulo_completado` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `id_systeme_contacto` varchar(64) NOT NULL,
  `id_systeme_curso` varchar(64) DEFAULT NULL,
  `id_systeme_modulo` varchar(64) NOT NULL,
  `modulo_id` bigint(20) DEFAULT NULL,
  `persona_id` bigint(20) DEFAULT NULL,
  `inscripcion_id` bigint(20) DEFAULT NULL,
  `completado_en` datetime(6) NOT NULL,
  `recibido_en` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  `evento_integracion_id` bigint(20) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `modulo_completado_id_systeme_contacto_id_systeme_modulo_unique` (`id_systeme_contacto`,`id_systeme_modulo`),
  KEY `modulo_completado_id_systeme_contacto_id_systeme_curso_index` (`id_systeme_contacto`,`id_systeme_curso`),
  KEY `modulo_completado_inscripcion_id_index` (`inscripcion_id`),
  KEY `modulo_completado_persona_id_index` (`persona_id`),
  KEY `modulo_completado_modulo_id_foreign` (`modulo_id`),
  KEY `modulo_completado_evento_integracion_id_foreign` (`evento_integracion_id`),
  CONSTRAINT `modulo_completado_evento_integracion_id_foreign` FOREIGN KEY (`evento_integracion_id`) REFERENCES `evento_integracion` (`id`) ON DELETE SET NULL,
  CONSTRAINT `modulo_completado_inscripcion_id_foreign` FOREIGN KEY (`inscripcion_id`) REFERENCES `inscripcion` (`id`) ON DELETE SET NULL,
  CONSTRAINT `modulo_completado_modulo_id_foreign` FOREIGN KEY (`modulo_id`) REFERENCES `modulo` (`id`) ON DELETE SET NULL,
  CONSTRAINT `modulo_completado_persona_id_foreign` FOREIGN KEY (`persona_id`) REFERENCES `persona` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `objetivo_pdi`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `objetivo_pdi` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `persona_id` bigint(20) NOT NULL,
  `empresa_id` bigint(20) NOT NULL,
  `competencia_id` bigint(20) DEFAULT NULL,
  `objetivo` varchar(255) NOT NULL,
  `indicador` varchar(255) NOT NULL,
  `meta` decimal(14,4) NOT NULL,
  `unidad` varchar(255) NOT NULL,
  `avance_pct` decimal(5,2) NOT NULL DEFAULT 0.00 CHECK (`avance_pct` between 0 and 100),
  `fecha_inicio` date NOT NULL,
  `fecha_limite` date DEFAULT NULL,
  `validado_por_id` bigint(20) DEFAULT NULL,
  `validado_en` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `persona_id` (`persona_id`),
  KEY `empresa_id` (`empresa_id`),
  KEY `competencia_id` (`competencia_id`),
  KEY `validado_por_id` (`validado_por_id`),
  CONSTRAINT `objetivo_pdi_ibfk_1` FOREIGN KEY (`persona_id`) REFERENCES `persona` (`id`),
  CONSTRAINT `objetivo_pdi_ibfk_2` FOREIGN KEY (`empresa_id`) REFERENCES `empresa` (`id`),
  CONSTRAINT `objetivo_pdi_ibfk_3` FOREIGN KEY (`competencia_id`) REFERENCES `competencia` (`id`),
  CONSTRAINT `objetivo_pdi_ibfk_4` FOREIGN KEY (`validado_por_id`) REFERENCES `persona` (`id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`fecha_limite` is null or `fecha_limite` >= `fecha_inicio`),
  CONSTRAINT `CONSTRAINT_2` CHECK (`validado_por_id` is null = (`validado_en` is null))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `operacion_systeme`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `operacion_systeme` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `tipo` varchar(50) NOT NULL,
  `estado` varchar(20) NOT NULL DEFAULT 'pendiente',
  `clave_idempotencia` varchar(191) NOT NULL,
  `payload` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`payload`)),
  `respuesta` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`respuesta`)),
  `codigo_http` smallint(5) unsigned DEFAULT NULL,
  `intentos` smallint(5) unsigned NOT NULL DEFAULT 0,
  `max_intentos` smallint(5) unsigned NOT NULL DEFAULT 8,
  `disponible_en` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  `ultimo_error` text DEFAULT NULL,
  `empresa_id` bigint(20) DEFAULT NULL,
  `persona_id` bigint(20) DEFAULT NULL,
  `solicitada_por` bigint(20) DEFAULT NULL,
  `referencia_tipo` varchar(50) DEFAULT NULL,
  `referencia_id` bigint(20) DEFAULT NULL,
  `creada_en` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  `actualizada_en` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  `completada_en` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `operacion_systeme_clave_idempotencia_unique` (`clave_idempotencia`),
  KEY `operacion_systeme_estado_disponible_en_index` (`estado`,`disponible_en`),
  KEY `operacion_systeme_referencia_tipo_referencia_id_index` (`referencia_tipo`,`referencia_id`),
  KEY `operacion_systeme_empresa_id_foreign` (`empresa_id`),
  KEY `operacion_systeme_persona_id_foreign` (`persona_id`),
  KEY `operacion_systeme_solicitada_por_foreign` (`solicitada_por`),
  CONSTRAINT `operacion_systeme_empresa_id_foreign` FOREIGN KEY (`empresa_id`) REFERENCES `empresa` (`id`),
  CONSTRAINT `operacion_systeme_persona_id_foreign` FOREIGN KEY (`persona_id`) REFERENCES `persona` (`id`),
  CONSTRAINT `operacion_systeme_solicitada_por_foreign` FOREIGN KEY (`solicitada_por`) REFERENCES `usuario` (`id`) ON DELETE SET NULL,
  CONSTRAINT `operacion_systeme_tipo` CHECK (`tipo` in ('buscar_o_crear_contacto','actualizar_contacto','asignar_etiqueta','quitar_etiqueta','crear_etiqueta','matricular','dar_de_baja_matricula','eliminar_contacto')),
  CONSTRAINT `operacion_systeme_estado` CHECK (`estado` in ('pendiente','en_proceso','completada','fallida','cancelada')),
  CONSTRAINT `operacion_systeme_intentos` CHECK (`intentos` <= `max_intentos`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `pago`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `pago` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `venta_id` bigint(20) NOT NULL,
  `monto` decimal(14,2) NOT NULL CHECK (`monto` > 0),
  `moneda` char(3) NOT NULL CHECK (`moneda` regexp '^[A-Z]{3}$'),
  `medio` varchar(255) NOT NULL CHECK (`medio` in ('mercado_pago','stripe','transferencia','otro')),
  `proveedor` varchar(255) NOT NULL,
  `id_transaccion` varchar(255) NOT NULL,
  `estado` varchar(255) NOT NULL CHECK (`estado` in ('pendiente','aprobado','rechazado','anulado','reembolsado')),
  `fecha` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  `comision` decimal(14,2) NOT NULL DEFAULT 0.00 CHECK (`comision` >= 0),
  PRIMARY KEY (`id`),
  UNIQUE KEY `proveedor` (`proveedor`,`id_transaccion`),
  KEY `venta_id` (`venta_id`),
  CONSTRAINT `pago_ibfk_1` FOREIGN KEY (`venta_id`) REFERENCES `venta` (`id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`comision` <= `monto`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_bin */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50003 TRIGGER pago_moneda_insert BEFORE INSERT ON pago
FOR EACH ROW
BEGIN
 DECLARE v_moneda CHAR(3);
 SELECT moneda INTO v_moneda FROM venta WHERE id=NEW.venta_id LOCK IN SHARE MODE;
 IF NOT(NEW.moneda <=> v_moneda) THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='La moneda del pago debe coincidir con la venta';
 END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_bin */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50003 TRIGGER pago_moneda_update BEFORE UPDATE ON pago
FOR EACH ROW
BEGIN
 DECLARE v_moneda CHAR(3);
 SELECT moneda INTO v_moneda FROM venta WHERE id=NEW.venta_id LOCK IN SHARE MODE;
 IF NOT(NEW.moneda <=> v_moneda) THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='La moneda del pago debe coincidir con la venta';
 END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
DROP TABLE IF EXISTS `pago_manual`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `pago_manual` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `pago_id` bigint(20) NOT NULL,
  `contrato_id` bigint(20) NOT NULL,
  `medio` varchar(20) NOT NULL,
  `comprobante` varchar(100) DEFAULT NULL,
  `nota` varchar(500) DEFAULT NULL,
  `registrado_por` bigint(20) DEFAULT NULL,
  `registrado_en` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  `anulado_por` bigint(20) DEFAULT NULL,
  `anulado_en` datetime(6) DEFAULT NULL,
  `motivo_anulacion` varchar(500) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `pago_manual_pago_id_unique` (`pago_id`),
  KEY `pago_manual_registrado_por_foreign` (`registrado_por`),
  KEY `pago_manual_anulado_por_foreign` (`anulado_por`),
  KEY `pago_manual_contrato_id_index` (`contrato_id`),
  KEY `pago_manual_comprobante_index` (`comprobante`),
  CONSTRAINT `pago_manual_anulado_por_foreign` FOREIGN KEY (`anulado_por`) REFERENCES `usuario` (`id`),
  CONSTRAINT `pago_manual_contrato_id_foreign` FOREIGN KEY (`contrato_id`) REFERENCES `contrato` (`id`),
  CONSTRAINT `pago_manual_pago_id_foreign` FOREIGN KEY (`pago_id`) REFERENCES `pago` (`id`),
  CONSTRAINT `pago_manual_registrado_por_foreign` FOREIGN KEY (`registrado_por`) REFERENCES `usuario` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `password_reset_tokens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `password_reset_tokens` (
  `email` varchar(255) NOT NULL,
  `token` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `persona`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `persona` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `nombres` varchar(255) NOT NULL CHECK (trim(`nombres`) <> ''),
  `apellidos` varchar(255) NOT NULL CHECK (trim(`apellidos`) <> ''),
  `tipo_documento` varchar(255) DEFAULT NULL,
  `numero_documento` varchar(255) DEFAULT NULL,
  `pais_documento` char(2) DEFAULT NULL,
  `email` varchar(255) NOT NULL CHECK (`email` = lcase(trim(`email`)) and `email` regexp '^[^[:space:]@]+@[^[:space:]@]+[.][^[:space:]@]+$'),
  `telefono` varchar(255) DEFAULT NULL,
  `pais` char(2) DEFAULT NULL,
  `region` varchar(255) DEFAULT NULL,
  `ciudad` varchar(255) DEFAULT NULL,
  `fecha_nacimiento` date DEFAULT NULL,
  `genero` varchar(255) DEFAULT NULL,
  `nivel_educacional` varchar(255) DEFAULT NULL,
  `linkedin` varchar(2048) DEFAULT NULL,
  `origen_lead` varchar(255) NOT NULL,
  `estado` varchar(255) NOT NULL DEFAULT 'lead' CHECK (`estado` in ('lead','alumno_activo','egresado','inactivo')),
  `id_systeme_contacto` varchar(255) DEFAULT NULL,
  `creado_en` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  `anonimizada_en` datetime(6) DEFAULT NULL,
  `bloqueada_en` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `tipo_documento` (`tipo_documento`,`pais_documento`,`numero_documento`),
  UNIQUE KEY `id_systeme_contacto` (`id_systeme_contacto`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`tipo_documento` <> 'rut' or `pais_documento` = 'CL' and `numero_documento` regexp '^[0-9]{7,8}-[0-9K]$'),
  CONSTRAINT `persona_anonimizada_sin_systeme` CHECK (`anonimizada_en` is null or `id_systeme_contacto` is null)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_bin */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50003 TRIGGER persona_rut_insert BEFORE INSERT ON persona
FOR EACH ROW
BEGIN
 DECLARE v_cuerpo VARCHAR(8);
 DECLARE v_dv CHAR(1);
 DECLARE v_esperado CHAR(1);
 DECLARE v_suma INT DEFAULT 0;
 DECLARE v_factor INT DEFAULT 2;
 DECLARE v_i INT;
 DECLARE v_resto INT;
 IF NEW.tipo_documento = 'rut' THEN
  IF NEW.numero_documento NOT REGEXP '^[0-9]{7,8}-[0-9K]$' THEN
   SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='RUT invalido: usar sin puntos, con guion y K mayuscula';
  END IF;
  SET v_cuerpo=SUBSTRING_INDEX(NEW.numero_documento,'-',1);
  SET v_dv=SUBSTRING_INDEX(NEW.numero_documento,'-',-1);
  IF CAST(v_cuerpo AS UNSIGNED)=0 THEN
   SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='RUT invalido: cuerpo cero';
  END IF;
  SET v_i=CHAR_LENGTH(v_cuerpo);
  WHILE v_i>0 DO
   SET v_suma=v_suma + CAST(SUBSTRING(v_cuerpo,v_i,1) AS UNSIGNED)*v_factor;
   SET v_factor=IF(v_factor=7,2,v_factor+1);
   SET v_i=v_i-1;
  END WHILE;
  SET v_resto=11-MOD(v_suma,11);
  SET v_esperado=CASE WHEN v_resto=11 THEN '0' WHEN v_resto=10 THEN 'K' ELSE CAST(v_resto AS CHAR) END;
  IF v_dv<>v_esperado THEN
   SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Digito verificador del RUT incorrecto';
  END IF;
 END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_bin */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50003 TRIGGER persona_rut_update BEFORE UPDATE ON persona
FOR EACH ROW
BEGIN
 DECLARE v_cuerpo VARCHAR(8);
 DECLARE v_dv CHAR(1);
 DECLARE v_esperado CHAR(1);
 DECLARE v_suma INT DEFAULT 0;
 DECLARE v_factor INT DEFAULT 2;
 DECLARE v_i INT;
 DECLARE v_resto INT;
 IF NEW.tipo_documento = 'rut' THEN
  IF NEW.numero_documento NOT REGEXP '^[0-9]{7,8}-[0-9K]$' THEN
   SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='RUT invalido: usar sin puntos, con guion y K mayuscula';
  END IF;
  SET v_cuerpo=SUBSTRING_INDEX(NEW.numero_documento,'-',1);
  SET v_dv=SUBSTRING_INDEX(NEW.numero_documento,'-',-1);
  IF CAST(v_cuerpo AS UNSIGNED)=0 THEN
   SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='RUT invalido: cuerpo cero';
  END IF;
  SET v_i=CHAR_LENGTH(v_cuerpo);
  WHILE v_i>0 DO
   SET v_suma=v_suma + CAST(SUBSTRING(v_cuerpo,v_i,1) AS UNSIGNED)*v_factor;
   SET v_factor=IF(v_factor=7,2,v_factor+1);
   SET v_i=v_i-1;
  END WHILE;
  SET v_resto=11-MOD(v_suma,11);
  SET v_esperado=CASE WHEN v_resto=11 THEN '0' WHEN v_resto=10 THEN 'K' ELSE CAST(v_resto AS CHAR) END;
  IF v_dv<>v_esperado THEN
   SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Digito verificador del RUT incorrecto';
  END IF;
 END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
DROP TABLE IF EXISTS `programa`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `programa` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `codigo` varchar(255) DEFAULT NULL,
  `nombre` varchar(255) NOT NULL,
  `descripcion` text DEFAULT NULL,
  `instructor` varchar(255) DEFAULT NULL,
  `imagen_url` varchar(2048) DEFAULT NULL,
  `url_publica` varchar(2048) DEFAULT NULL,
  `version` varchar(255) DEFAULT NULL,
  `linea` varchar(255) DEFAULT NULL CHECK (`linea` in ('abierto','corporativo','in_company')),
  `modalidad` varchar(255) DEFAULT NULL CHECK (`modalidad` in ('sincronica','asincronica','mixta')),
  `categoria` varchar(255) DEFAULT NULL,
  `horas` decimal(8,2) DEFAULT NULL CHECK (`horas` > 0),
  `duracion_descripcion` varchar(255) DEFAULT NULL,
  `objetivos` text DEFAULT NULL,
  `requisitos` text DEFAULT NULL,
  `precio_lista` decimal(14,2) DEFAULT NULL CHECK (`precio_lista` >= 0),
  `moneda` char(3) NOT NULL DEFAULT 'CLP' CHECK (`moneda` regexp '^[A-Z]{3}$'),
  `codigo_sence` varchar(255) DEFAULT NULL,
  `id_systeme_curso` varchar(255) DEFAULT NULL,
  `systeme_activo` tinyint(1) DEFAULT NULL,
  `systeme_presente` tinyint(1) DEFAULT NULL,
  `systeme_creado_en` datetime DEFAULT NULL,
  `sincronizado_en` datetime DEFAULT NULL,
  `sincronizacion_mensaje` varchar(500) DEFAULT NULL,
  `estructura_estado` varchar(30) DEFAULT NULL CHECK (`estructura_estado` in ('completa','pendiente_paginacion','error')),
  `estructura_intentada_en` datetime DEFAULT NULL,
  `estructura_confirmada_en` datetime DEFAULT NULL,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `systeme_etiquetas_acceso` longtext DEFAULT NULL CHECK (json_valid(`systeme_etiquetas_acceso`)),
  PRIMARY KEY (`id`),
  UNIQUE KEY `codigo` (`codigo`,`version`),
  UNIQUE KEY `id_systeme_curso` (`id_systeme_curso`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `programa_competencia`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `programa_competencia` (
  `programa_id` bigint(20) NOT NULL,
  `competencia_id` bigint(20) NOT NULL,
  PRIMARY KEY (`programa_id`,`competencia_id`),
  KEY `competencia_id` (`competencia_id`),
  CONSTRAINT `programa_competencia_ibfk_1` FOREIGN KEY (`programa_id`) REFERENCES `programa` (`id`),
  CONSTRAINT `programa_competencia_ibfk_2` FOREIGN KEY (`competencia_id`) REFERENCES `competencia` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `regla_automatica`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `regla_automatica` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `empresa_id` bigint(20) DEFAULT NULL,
  `nombre` varchar(255) NOT NULL,
  `evento` varchar(40) NOT NULL DEFAULT 'CONTACT_TAG_ADDED',
  `condicion` longtext NOT NULL CHECK (json_type(`condicion`) = 'OBJECT'),
  `accion` longtext NOT NULL CHECK (json_type(`accion`) = 'OBJECT'),
  `activa` tinyint(1) NOT NULL DEFAULT 0,
  `version` int(11) NOT NULL DEFAULT 1 CHECK (`version` > 0),
  `creada_por` bigint(20) DEFAULT NULL,
  `creada_en` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  `actualizada_en` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  PRIMARY KEY (`id`),
  KEY `empresa_id` (`empresa_id`),
  KEY `regla_automatica_evento_index` (`evento`,`activa`),
  KEY `regla_automatica_creada_por_fk` (`creada_por`),
  CONSTRAINT `regla_automatica_creada_por_fk` FOREIGN KEY (`creada_por`) REFERENCES `usuario` (`id`) ON DELETE SET NULL,
  CONSTRAINT `regla_automatica_ibfk_1` FOREIGN KEY (`empresa_id`) REFERENCES `empresa` (`id`),
  CONSTRAINT `regla_automatica_evento` CHECK (`evento` in ('CONTACT_TAG_ADDED','CONTACT_TAG_REMOVED'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `regla_ejecucion`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `regla_ejecucion` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `regla_id` bigint(20) NOT NULL,
  `regla_version` int(11) NOT NULL,
  `evento_integracion_id` bigint(20) DEFAULT NULL,
  `persona_id` bigint(20) DEFAULT NULL,
  `resultado` varchar(20) NOT NULL,
  `detalle` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`detalle`)),
  `probada_por` bigint(20) DEFAULT NULL,
  `ejecutada_en` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  PRIMARY KEY (`id`),
  KEY `regla_ejecucion_regla_index` (`regla_id`,`ejecutada_en`),
  KEY `regla_ejecucion_evento_fk` (`evento_integracion_id`),
  KEY `regla_ejecucion_persona_fk` (`persona_id`),
  KEY `regla_ejecucion_probada_por_fk` (`probada_por`),
  CONSTRAINT `regla_ejecucion_evento_fk` FOREIGN KEY (`evento_integracion_id`) REFERENCES `evento_integracion` (`id`) ON DELETE SET NULL,
  CONSTRAINT `regla_ejecucion_persona_fk` FOREIGN KEY (`persona_id`) REFERENCES `persona` (`id`) ON DELETE SET NULL,
  CONSTRAINT `regla_ejecucion_probada_por_fk` FOREIGN KEY (`probada_por`) REFERENCES `usuario` (`id`) ON DELETE SET NULL,
  CONSTRAINT `regla_ejecucion_regla_fk` FOREIGN KEY (`regla_id`) REFERENCES `regla_automatica` (`id`),
  CONSTRAINT `regla_ejecucion_resultado` CHECK (`resultado` in ('ejecutada','omitida','error','simulada')),
  CONSTRAINT `regla_ejecucion_origen` CHECK (`resultado` = 'simulada' and `probada_por` is not null or `resultado` <> 'simulada' and `evento_integracion_id` is not null)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `reporte_destinatario`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `reporte_destinatario` (
  `reporte_id` bigint(20) NOT NULL,
  `contacto_id` bigint(20) NOT NULL,
  `empresa_id` bigint(20) NOT NULL,
  PRIMARY KEY (`reporte_id`,`contacto_id`),
  KEY `reporte_id` (`reporte_id`,`empresa_id`),
  KEY `contacto_id` (`contacto_id`,`empresa_id`),
  CONSTRAINT `reporte_destinatario_ibfk_1` FOREIGN KEY (`reporte_id`, `empresa_id`) REFERENCES `reporte_programado` (`id`, `empresa_id`),
  CONSTRAINT `reporte_destinatario_ibfk_2` FOREIGN KEY (`contacto_id`, `empresa_id`) REFERENCES `contacto_empresa` (`id`, `empresa_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `reporte_envio`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `reporte_envio` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `reporte_id` bigint(20) NOT NULL,
  `empresa_id` bigint(20) NOT NULL,
  `programado_para` datetime(6) NOT NULL,
  `estado` varchar(20) NOT NULL,
  `destinatarios` smallint(5) unsigned NOT NULL DEFAULT 0,
  `resumen` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`resumen`)),
  `error` text DEFAULT NULL,
  `procesado_en` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `reporte_envio_turno_unique` (`reporte_id`,`programado_para`),
  KEY `reporte_envio_empresa_index` (`empresa_id`,`procesado_en`),
  CONSTRAINT `reporte_envio_empresa_fk` FOREIGN KEY (`empresa_id`) REFERENCES `empresa` (`id`),
  CONSTRAINT `reporte_envio_reporte_fk` FOREIGN KEY (`reporte_id`) REFERENCES `reporte_programado` (`id`),
  CONSTRAINT `reporte_envio_estado` CHECK (`estado` in ('enviado','sin_destinatarios','fallido'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `reporte_programado`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `reporte_programado` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `empresa_id` bigint(20) NOT NULL,
  `nombre` varchar(255) NOT NULL,
  `tipo` varchar(255) NOT NULL,
  `frecuencia` varchar(255) NOT NULL CHECK (`frecuencia` in ('diaria','semanal','mensual','trimestral')),
  `zona_horaria` varchar(255) NOT NULL DEFAULT 'America/Santiago',
  `proxima_ejecucion` datetime(6) DEFAULT NULL,
  `activo` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `id` (`id`,`empresa_id`),
  KEY `empresa_id` (`empresa_id`),
  CONSTRAINT `reporte_programado_ibfk_1` FOREIGN KEY (`empresa_id`) REFERENCES `empresa` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `resultado_evaluacion`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `resultado_evaluacion` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `inscripcion_id` bigint(20) NOT NULL,
  `instrumento_id` bigint(20) NOT NULL,
  `cohorte_id` bigint(20) NOT NULL,
  `intento` int(11) NOT NULL DEFAULT 1 CHECK (`intento` > 0),
  `puntaje` decimal(10,2) NOT NULL,
  `nota` decimal(3,2) DEFAULT NULL CHECK (`nota` between 1 and 7),
  `fecha` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  `tipo_evaluador` varchar(255) NOT NULL CHECK (`tipo_evaluador` in ('autoevaluacion','jefe','par','colaborador','facilitador')),
  `evaluador_persona_id` bigint(20) DEFAULT NULL,
  `momento` varchar(255) NOT NULL CHECK (`momento` in ('pre','durante','post')),
  PRIMARY KEY (`id`),
  KEY `inscripcion_id` (`inscripcion_id`,`cohorte_id`),
  KEY `instrumento_id` (`instrumento_id`,`cohorte_id`),
  KEY `evaluador_persona_id` (`evaluador_persona_id`),
  CONSTRAINT `resultado_evaluacion_ibfk_1` FOREIGN KEY (`inscripcion_id`, `cohorte_id`) REFERENCES `inscripcion` (`id`, `cohorte_id`),
  CONSTRAINT `resultado_evaluacion_ibfk_2` FOREIGN KEY (`instrumento_id`, `cohorte_id`) REFERENCES `instrumento` (`id`, `cohorte_id`),
  CONSTRAINT `resultado_evaluacion_ibfk_3` FOREIGN KEY (`evaluador_persona_id`) REFERENCES `persona` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `reunion`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `reunion` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `solicitud_reunion_id` bigint(20) DEFAULT NULL,
  `proveedor` varchar(255) NOT NULL DEFAULT 'calendly',
  `estado` varchar(255) NOT NULL,
  `id_externo_invitado` varchar(512) NOT NULL,
  `id_externo_evento` varchar(512) NOT NULL,
  `correlacion` varchar(255) NOT NULL DEFAULT 'pendiente_revision',
  `invitado_nombre` varchar(255) DEFAULT NULL,
  `invitado_email` varchar(255) DEFAULT NULL,
  `invitado_zona_horaria` varchar(255) DEFAULT NULL,
  `responsable_nombre` varchar(255) DEFAULT NULL,
  `responsable_email` varchar(255) DEFAULT NULL,
  `responsable_id_externo` varchar(512) DEFAULT NULL,
  `inicio` datetime(6) NOT NULL,
  `fin` datetime(6) NOT NULL,
  `enlace_videollamada` varchar(2048) DEFAULT NULL,
  `enlace_cancelar` varchar(2048) DEFAULT NULL,
  `enlace_reprogramar` varchar(2048) DEFAULT NULL,
  `cancelada_en` datetime(6) DEFAULT NULL,
  `cancelada_por_tipo` varchar(255) DEFAULT NULL,
  `motivo_cancelacion` text DEFAULT NULL,
  `reprogramada_desde_id` bigint(20) DEFAULT NULL,
  `reprogramada_desde_invitado` varchar(512) DEFAULT NULL,
  `reprogramada_a_invitado` varchar(512) DEFAULT NULL,
  `ultimo_evento_en` datetime(6) DEFAULT NULL,
  `registrada_en` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  `actualizado_en` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `reunion_id_externo_invitado_unique` (`id_externo_invitado`),
  KEY `reunion_id_externo_evento_index` (`id_externo_evento`),
  KEY `reunion_solicitud_reunion_id_foreign` (`solicitud_reunion_id`),
  KEY `reunion_reprogramada_desde_id_foreign` (`reprogramada_desde_id`),
  KEY `reunion_estado_inicio_index` (`estado`,`inicio`),
  KEY `reunion_reprogramada_a_invitado_index` (`reprogramada_a_invitado`),
  KEY `reunion_reprogramada_desde_invitado_index` (`reprogramada_desde_invitado`),
  CONSTRAINT `reunion_reprogramada_desde_id_foreign` FOREIGN KEY (`reprogramada_desde_id`) REFERENCES `reunion` (`id`) ON DELETE SET NULL,
  CONSTRAINT `reunion_solicitud_reunion_id_foreign` FOREIGN KEY (`solicitud_reunion_id`) REFERENCES `solicitud_reunion` (`id`) ON DELETE SET NULL,
  CONSTRAINT `reunion_estado` CHECK (`estado` in ('confirmada','cancelada','reprogramada')),
  CONSTRAINT `reunion_correlacion` CHECK (`correlacion` in ('utm_content','conciliacion_email','reprogramacion','manual','pendiente_revision','ambigua')),
  CONSTRAINT `reunion_horario` CHECK (`fin` > `inicio`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rubro`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `rubro` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `nombre` varchar(255) NOT NULL CHECK (trim(`nombre`) <> ''),
  PRIMARY KEY (`id`),
  UNIQUE KEY `nombre` (`nombre`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `satisfaccion`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `satisfaccion` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `inscripcion_id` bigint(20) NOT NULL,
  `cohorte_id` bigint(20) NOT NULL,
  `facilitador_id` bigint(20) DEFAULT NULL,
  `fecha` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  `nota_programa` decimal(3,2) DEFAULT NULL CHECK (`nota_programa` between 1 and 7),
  `nota_facilitador` decimal(3,2) DEFAULT NULL CHECK (`nota_facilitador` between 1 and 7),
  `nps` int(11) DEFAULT NULL CHECK (`nps` between 0 and 10),
  `aplicabilidad` int(11) DEFAULT NULL CHECK (`aplicabilidad` between 1 and 5),
  `comentario` text DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `inscripcion_id` (`inscripcion_id`,`cohorte_id`),
  KEY `facilitador_id` (`facilitador_id`,`cohorte_id`),
  CONSTRAINT `satisfaccion_ibfk_1` FOREIGN KEY (`inscripcion_id`, `cohorte_id`) REFERENCES `inscripcion` (`id`, `cohorte_id`),
  CONSTRAINT `satisfaccion_ibfk_2` FOREIGN KEY (`facilitador_id`, `cohorte_id`) REFERENCES `facilitador_cohorte` (`facilitador_id`, `cohorte_id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`nota_facilitador` is null or `facilitador_id` is not null)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `sesion`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sesion` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `cohorte_id` bigint(20) NOT NULL,
  `facilitador_id` bigint(20) NOT NULL,
  `inicio` datetime(6) NOT NULL,
  `fin` datetime(6) NOT NULL,
  `tema` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `id` (`id`,`cohorte_id`),
  KEY `facilitador_id` (`facilitador_id`,`cohorte_id`),
  KEY `cohorte_id` (`cohorte_id`),
  CONSTRAINT `sesion_ibfk_1` FOREIGN KEY (`facilitador_id`, `cohorte_id`) REFERENCES `facilitador_cohorte` (`facilitador_id`, `cohorte_id`),
  CONSTRAINT `sesion_ibfk_2` FOREIGN KEY (`cohorte_id`) REFERENCES `cohorte` (`id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`fin` > `inicio`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `sessions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sessions` (
  `id` varchar(255) NOT NULL,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` text DEFAULT NULL,
  `payload` longtext NOT NULL,
  `last_activity` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `sessions_user_id_index` (`user_id`),
  KEY `sessions_last_activity_index` (`last_activity`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `solicitud_datos`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `solicitud_datos` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `persona_id` bigint(20) NOT NULL,
  `tipo` varchar(255) NOT NULL,
  `canal` varchar(30) NOT NULL DEFAULT 'correo',
  `fecha` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  `vence_en` datetime(6) DEFAULT NULL,
  `prorrogada_en` datetime(6) DEFAULT NULL,
  `motivo_prorroga` text DEFAULT NULL,
  `identidad_verificada_en` datetime(6) DEFAULT NULL,
  `identidad_verificada_por` bigint(20) DEFAULT NULL,
  `identidad_metodo` varchar(255) DEFAULT NULL,
  `detalle` text NOT NULL,
  `estado` varchar(255) NOT NULL DEFAULT 'pendiente' CHECK (`estado` in ('pendiente','en_proceso','respondida','rechazada')),
  `respuesta` text DEFAULT NULL,
  `respondida_en` datetime(6) DEFAULT NULL,
  `responsable_id` bigint(20) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `persona_id` (`persona_id`),
  KEY `responsable_id` (`responsable_id`),
  KEY `solicitud_datos_estado_vence_index` (`estado`,`vence_en`),
  KEY `solicitud_datos_verificador_fk` (`identidad_verificada_por`),
  CONSTRAINT `solicitud_datos_ibfk_1` FOREIGN KEY (`persona_id`) REFERENCES `persona` (`id`),
  CONSTRAINT `solicitud_datos_ibfk_2` FOREIGN KEY (`responsable_id`) REFERENCES `usuario` (`id`),
  CONSTRAINT `solicitud_datos_verificador_fk` FOREIGN KEY (`identidad_verificada_por`) REFERENCES `usuario` (`id`) ON DELETE SET NULL,
  CONSTRAINT `CONSTRAINT_1` CHECK (`respondida_en` is null or `respondida_en` >= `fecha`),
  CONSTRAINT `solicitud_datos_tipo` CHECK (`tipo` in ('acceso','rectificacion','eliminacion','oposicion','portabilidad','bloqueo','otra')),
  CONSTRAINT `solicitud_datos_canal` CHECK (`canal` in ('correo','formulario_web','presencial','telefono','carta','empresa_cliente','otro')),
  CONSTRAINT `solicitud_datos_prorroga` CHECK (`prorrogada_en` is null or `vence_en` is not null),
  CONSTRAINT `solicitud_datos_identidad` CHECK (`identidad_verificada_en` is null or `identidad_verificada_por` is not null and `identidad_metodo` is not null)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `solicitud_reunion`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `solicitud_reunion` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `public_id` char(36) NOT NULL,
  `origen` varchar(255) NOT NULL DEFAULT 'landing',
  `estado` varchar(255) NOT NULL DEFAULT 'solicitud_recibida',
  `nombre_completo` varchar(255) NOT NULL,
  `email` varchar(255) NOT NULL,
  `empresa` varchar(255) NOT NULL,
  `cargo` varchar(255) NOT NULL,
  `tamano_organizacion` varchar(255) NOT NULL,
  `desafio` text NOT NULL,
  `persona_id` bigint(20) DEFAULT NULL,
  `vinculacion_persona` varchar(255) NOT NULL DEFAULT 'sin_coincidencia',
  `notas_reunion` text DEFAULT NULL,
  `resultado_comercial` varchar(255) DEFAULT NULL,
  `proxima_accion` text DEFAULT NULL,
  `proxima_accion_fecha` date DEFAULT NULL,
  `seguimiento_actualizado_por` bigint(20) unsigned DEFAULT NULL,
  `seguimiento_actualizado_en` datetime(6) DEFAULT NULL,
  `solicitado_en` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  `actualizado_en` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `solicitud_reunion_public_id_unique` (`public_id`),
  KEY `solicitud_reunion_persona_id_foreign` (`persona_id`),
  KEY `solicitud_reunion_estado_solicitado_en_index` (`estado`,`solicitado_en`),
  KEY `solicitud_reunion_email_index` (`email`),
  CONSTRAINT `solicitud_reunion_persona_id_foreign` FOREIGN KEY (`persona_id`) REFERENCES `persona` (`id`) ON DELETE SET NULL,
  CONSTRAINT `solicitud_reunion_estado` CHECK (`estado` in ('solicitud_recibida','reunion_confirmada','cancelada','reprogramada')),
  CONSTRAINT `solicitud_reunion_vinculacion` CHECK (`vinculacion_persona` in ('vinculada','sin_coincidencia','conflicto')),
  CONSTRAINT `solicitud_reunion_resultado` CHECK (`resultado_comercial` is null or `resultado_comercial` in ('pendiente','interesado','propuesta_enviada','ganado','perdido','no_asistio','sin_interes')),
  CONSTRAINT `solicitud_reunion_email` CHECK (`email` = lcase(trim(`email`)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `users` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `email` varchar(255) NOT NULL,
  `email_verified_at` timestamp NULL DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 0,
  `last_login_at` timestamp NULL DEFAULT NULL,
  `remember_token` varchar(100) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `users_email_unique` (`email`),
  KEY `users_is_active_index` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `usuario`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `usuario` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `persona_id` bigint(20) DEFAULT NULL,
  `proveedor_auth` varchar(255) NOT NULL,
  `sujeto_auth` varchar(255) NOT NULL,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `proveedor_auth` (`proveedor_auth`,`sujeto_auth`),
  UNIQUE KEY `persona_id` (`persona_id`),
  CONSTRAINT `usuario_ibfk_1` FOREIGN KEY (`persona_id`) REFERENCES `persona` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `usuario_rol`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `usuario_rol` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `usuario_id` bigint(20) NOT NULL,
  `rol` varchar(255) NOT NULL CHECK (`rol` in ('administrador_nm','rrhh','facilitador','alumno')),
  `empresa_id` bigint(20) DEFAULT NULL,
  `empresa_scope` bigint(20) GENERATED ALWAYS AS (coalesce(`empresa_id`,0)) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `usuario_id` (`usuario_id`,`rol`,`empresa_scope`),
  KEY `empresa_id` (`empresa_id`),
  CONSTRAINT `usuario_rol_ibfk_1` FOREIGN KEY (`usuario_id`) REFERENCES `usuario` (`id`),
  CONSTRAINT `usuario_rol_ibfk_2` FOREIGN KEY (`empresa_id`) REFERENCES `empresa` (`id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`rol` = 'rrhh' and `empresa_id` is not null or `rol` <> 'rrhh' and `empresa_id` is null)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `v_asistencia_inscripcion`;
/*!50001 DROP VIEW IF EXISTS `v_asistencia_inscripcion`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8;
/*!50001 CREATE VIEW `v_asistencia_inscripcion` AS SELECT
 1 AS `inscripcion_id`,
  1 AS `sesiones_finalizadas`,
  1 AS `sesiones_registradas`,
  1 AS `asistencia_pct`,
  1 AS `minutos_conectados` */;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `v_historial_formacion`;
/*!50001 DROP VIEW IF EXISTS `v_historial_formacion`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8;
/*!50001 CREATE VIEW `v_historial_formacion` AS SELECT
 1 AS `inscripcion_id`,
  1 AS `empresa_id`,
  1 AS `razon_social`,
  1 AS `persona_id`,
  1 AS `nombres`,
  1 AS `apellidos`,
  1 AS `numero_documento`,
  1 AS `email`,
  1 AS `area`,
  1 AS `cargo`,
  1 AS `nivel_jerarquico`,
  1 AS `codigo`,
  1 AS `programa`,
  1 AS `cohorte_id`,
  1 AS `fecha_inicio`,
  1 AS `fecha_fin`,
  1 AS `estado`,
  1 AS `avance_pct`,
  1 AS `asistencia_pct`,
  1 AS `nota_final`,
  1 AS `plazo`,
  1 AS `ultimo_ingreso`,
  1 AS `ultimo_avance_en` */;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `v_indicadores_cohorte`;
/*!50001 DROP VIEW IF EXISTS `v_indicadores_cohorte`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8;
/*!50001 CREATE VIEW `v_indicadores_cohorte` AS SELECT
 1 AS `cohorte_id`,
  1 AS `inscritos`,
  1 AS `aprobados`,
  1 AS `reprobados`,
  1 AS `retirados`,
  1 AS `finalizacion_pct`,
  1 AS `abandono_pct` */;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `v_ingresos_canal`;
/*!50001 DROP VIEW IF EXISTS `v_ingresos_canal`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8;
/*!50001 CREATE VIEW `v_ingresos_canal` AS SELECT
 1 AS `canal`,
  1 AS `moneda`,
  1 AS `mes`,
  1 AS `cobros_aprobados`,
  1 AS `comisiones`,
  1 AS `neto_comisiones` */;
SET character_set_client = @saved_cs_client;
DROP TABLE IF EXISTS `venta`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `venta` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `persona_pagadora_id` bigint(20) DEFAULT NULL,
  `empresa_pagadora_id` bigint(20) DEFAULT NULL,
  `contrato_id` bigint(20) DEFAULT NULL,
  `vendedor_id` bigint(20) DEFAULT NULL,
  `fecha` datetime(6) NOT NULL DEFAULT current_timestamp(6),
  `moneda` char(3) NOT NULL DEFAULT 'CLP' CHECK (`moneda` regexp '^[A-Z]{3}$'),
  `canal` varchar(255) NOT NULL,
  `campana` varchar(255) DEFAULT NULL,
  `cupon` varchar(255) DEFAULT NULL,
  `id_systeme_pedido` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `id_systeme_pedido` (`id_systeme_pedido`),
  KEY `persona_pagadora_id` (`persona_pagadora_id`),
  KEY `empresa_pagadora_id` (`empresa_pagadora_id`),
  KEY `contrato_id` (`contrato_id`),
  KEY `vendedor_id` (`vendedor_id`),
  CONSTRAINT `venta_ibfk_1` FOREIGN KEY (`persona_pagadora_id`) REFERENCES `persona` (`id`),
  CONSTRAINT `venta_ibfk_2` FOREIGN KEY (`empresa_pagadora_id`) REFERENCES `empresa` (`id`),
  CONSTRAINT `venta_ibfk_3` FOREIGN KEY (`contrato_id`) REFERENCES `contrato` (`id`),
  CONSTRAINT `venta_ibfk_4` FOREIGN KEY (`vendedor_id`) REFERENCES `usuario` (`id`),
  CONSTRAINT `CONSTRAINT_1` CHECK ((`persona_pagadora_id` is not null) + (`empresa_pagadora_id` is not null) = 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_bin */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
/*!50003 CREATE*/ /*!50003 TRIGGER venta_bloquear_moneda BEFORE UPDATE ON venta
FOR EACH ROW
BEGIN
 IF NOT(NEW.moneda <=> OLD.moneda)
 AND EXISTS(SELECT 1 FROM pago WHERE venta_id=OLD.id) THEN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='No cambiar la moneda de una venta con pagos';
 END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
DROP TABLE IF EXISTS `venta_detalle`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `venta_detalle` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `venta_id` bigint(20) NOT NULL,
  `programa_id` bigint(20) NOT NULL,
  `inscripcion_id` bigint(20) DEFAULT NULL,
  `descripcion` text NOT NULL,
  `cantidad` int(11) NOT NULL CHECK (`cantidad` > 0),
  `precio_unitario` decimal(14,2) NOT NULL CHECK (`precio_unitario` >= 0),
  `descuento` decimal(14,2) NOT NULL DEFAULT 0.00 CHECK (`descuento` >= 0),
  `total` decimal(14,2) GENERATED ALWAYS AS (`cantidad` * `precio_unitario` - `descuento`) STORED,
  PRIMARY KEY (`id`),
  KEY `venta_id` (`venta_id`),
  KEY `programa_id` (`programa_id`),
  KEY `inscripcion_id` (`inscripcion_id`),
  CONSTRAINT `venta_detalle_ibfk_1` FOREIGN KEY (`venta_id`) REFERENCES `venta` (`id`),
  CONSTRAINT `venta_detalle_ibfk_2` FOREIGN KEY (`programa_id`) REFERENCES `programa` (`id`),
  CONSTRAINT `venta_detalle_ibfk_3` FOREIGN KEY (`inscripcion_id`) REFERENCES `inscripcion` (`id`),
  CONSTRAINT `CONSTRAINT_1` CHECK (`descuento` <= `cantidad` * `precio_unitario`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!50001 DROP VIEW IF EXISTS `v_asistencia_inscripcion`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_bin */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 SQL SECURITY INVOKER */
/*!50001 VIEW `v_asistencia_inscripcion` AS select `i`.`id` AS `inscripcion_id`,count(`s`.`id`) AS `sesiones_finalizadas`,count(case when `a`.`estado` in ('presente','ausente') then `s`.`id` end) AS `sesiones_registradas`,case when count(`s`.`id`) = 0 or count(case when `a`.`estado` in ('presente','ausente') then `s`.`id` end) < count(`s`.`id`) then NULL else round(100.0 * sum(case when `a`.`estado` = 'presente' then timestampdiff(SECOND,`s`.`inicio`,`s`.`fin`) else 0 end) / nullif(sum(timestampdiff(SECOND,`s`.`inicio`,`s`.`fin`)),0),2) end AS `asistencia_pct`,sum(`a`.`minutos_conectados`) AS `minutos_conectados` from ((`inscripcion` `i` left join `sesion` `s` on(`s`.`cohorte_id` = `i`.`cohorte_id` and `s`.`fin` <= utc_timestamp(6))) left join `asistencia` `a` on(`a`.`sesion_id` = `s`.`id` and `a`.`inscripcion_id` = `i`.`id`)) group by `i`.`id` */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!50001 DROP VIEW IF EXISTS `v_historial_formacion`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_bin */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 SQL SECURITY INVOKER */
/*!50001 VIEW `v_historial_formacion` AS select `i`.`id` AS `inscripcion_id`,`i`.`empresa_id` AS `empresa_id`,`e`.`razon_social` AS `razon_social`,`p`.`id` AS `persona_id`,`p`.`nombres` AS `nombres`,`p`.`apellidos` AS `apellidos`,`p`.`numero_documento` AS `numero_documento`,`p`.`email` AS `email`,`h`.`area` AS `area`,`h`.`cargo` AS `cargo`,`h`.`nivel_jerarquico` AS `nivel_jerarquico`,`pr`.`codigo` AS `codigo`,`pr`.`nombre` AS `programa`,`c`.`id` AS `cohorte_id`,`c`.`fecha_inicio` AS `fecha_inicio`,`c`.`fecha_fin` AS `fecha_fin`,`i`.`estado` AS `estado`,`i`.`avance_pct` AS `avance_pct`,`a`.`asistencia_pct` AS `asistencia_pct`,`i`.`nota_final` AS `nota_final`,`i`.`plazo` AS `plazo`,`i`.`ultimo_ingreso` AS `ultimo_ingreso`,`i`.`ultimo_avance_en` AS `ultimo_avance_en` from ((((((`inscripcion` `i` join `persona` `p` on(`p`.`id` = `i`.`persona_id`)) join `cohorte` `c` on(`c`.`id` = `i`.`cohorte_id`)) join `programa` `pr` on(`pr`.`id` = `c`.`programa_id`)) left join `empresa` `e` on(`e`.`id` = `i`.`empresa_id`)) left join `historial_laboral` `h` on(`h`.`id` = `i`.`historial_laboral_id`)) left join `v_asistencia_inscripcion` `a` on(`a`.`inscripcion_id` = `i`.`id`)) */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!50001 DROP VIEW IF EXISTS `v_indicadores_cohorte`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_bin */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 SQL SECURITY INVOKER */
/*!50001 VIEW `v_indicadores_cohorte` AS select `inscripcion`.`cohorte_id` AS `cohorte_id`,count(0) AS `inscritos`,sum(case when `inscripcion`.`estado` = 'aprobado' then 1 else 0 end) AS `aprobados`,sum(case when `inscripcion`.`estado` = 'reprobado' then 1 else 0 end) AS `reprobados`,sum(case when `inscripcion`.`estado` = 'retirado' then 1 else 0 end) AS `retirados`,round(100.0 * sum(case when `inscripcion`.`estado` in ('aprobado','reprobado') then 1 else 0 end) / nullif(count(0),0),2) AS `finalizacion_pct`,round(100.0 * sum(case when `inscripcion`.`estado` = 'retirado' then 1 else 0 end) / nullif(count(0),0),2) AS `abandono_pct` from `inscripcion` group by `inscripcion`.`cohorte_id` */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!50001 DROP VIEW IF EXISTS `v_ingresos_canal`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_bin */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 SQL SECURITY INVOKER */
/*!50001 VIEW `v_ingresos_canal` AS select `v`.`canal` AS `canal`,`p`.`moneda` AS `moneda`,date_format(`p`.`fecha`,'%Y-%m-01') AS `mes`,sum(`p`.`monto`) AS `cobros_aprobados`,sum(`p`.`comision`) AS `comisiones`,sum(`p`.`monto` - `p`.`comision`) AS `neto_comisiones` from (`pago` `p` join `venta` `v` on(`v`.`id` = `p`.`venta_id`)) where `p`.`estado` = 'aprobado' group by `v`.`canal`,`p`.`moneda`,date_format(`p`.`fecha`,'%Y-%m-01') */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (1,'0001_01_01_000000_create_users_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (2,'0001_01_01_000001_create_cache_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (3,'0001_01_01_000002_create_jobs_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (4,'2026_10_26_000100_add_is_active_to_users_table',2);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (5,'2026_11_04_000100_add_systeme_sync_fields_to_programa_modulo_leccion',3);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (6,'2026_11_06_000100_create_inscripcion_systeme_table',4);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (7,'2026_11_19_000100_create_solicitud_reunion_y_reunion_tables',5);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (8,'2026_11_25_000100_create_operacion_systeme_table',6);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (9,'2026_11_25_000200_create_modulo_completado_table',6);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (10,'2026_11_25_000300_add_systeme_tag_to_empresa_table',6);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (11,'2026_11_26_000100_ampliar_solicitud_datos_table',7);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (12,'2026_11_26_000200_add_privacidad_to_persona_table',7);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (13,'2026_11_26_000300_add_base_legal_to_consentimiento_table',7);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (14,'2026_11_27_000100_create_cupo_contrato_table',8);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (15,'2026_11_27_000200_create_licencia_table',8);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (16,'2026_11_27_000300_create_licencia_movimiento_table',8);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (17,'2026_11_28_000100_create_carga_nomina_table',9);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (18,'2026_11_28_000200_create_carga_nomina_fila_table',9);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (19,'2026_11_29_000100_add_portal_to_contacto_empresa_table',10);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (20,'2026_11_30_000100_add_origen_to_auditoria_acceso_table',11);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (21,'2026_11_30_000200_ajustar_regla_automatica_y_crear_regla_ejecucion',11);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (22,'2026_11_30_000300_create_reporte_envio_table',11);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (24,'2026_12_01_000100_ajustar_estados_y_codigo_de_cohorte',12);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (25,'2026_12_01_000200_create_cuestionario_tables',13);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (26,'2026_12_01_000300_create_cuestionario_intento_tables',14);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (27,'2026_12_01_000400_add_recordatorio_to_cuestionario_intento',15);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (28,'2026_12_03_000100_add_etiquetas_acceso_to_programa_table',16);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (29,'2026_12_03_000200_create_acceso_movimiento_table',16);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (30,'2026_12_10_000100_create_ec_resultados_tables',17);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (31,'2026_12_10_000200_create_ec_correo_excluido_table',18);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (32,'2026_12_11_000100_create_ec_empresa_planilla_table',19);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (33,'2026_12_14_000100_create_acceso_evento_sync_table',20);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (34,'2026_12_14_000200_add_detalle_to_auditoria_acceso_table',21);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (35,'2026_12_16_000100_create_pago_manual_table',22);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (36,'2026_12_16_000200_corregir_horas_guardadas_en_hora_local',23);
