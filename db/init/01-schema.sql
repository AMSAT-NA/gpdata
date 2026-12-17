-- gpdata schema, run by the mariadb container on an empty data volume.
-- Taken from the newark192 database (MySQL 8.0) on 2026-12-16.
--
-- satellites: one row per satellite, the source for every bulletin.
-- users:      admin logins for the web pages (bcrypt hashes).
-- The per-satellite element history lives in a second database
-- (MYSQL_HISTORY_DATABASE, default sat_tle), one table per satellite,
-- created by the element updater; 00-databases.sh creates the database.

CREATE TABLE IF NOT EXISTS `satellites` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `AMSAT_NAME` varchar(100) DEFAULT NULL,
  `website` varchar(255) DEFAULT NULL,
  `date` varchar(50) DEFAULT NULL,
  `status` varchar(20) DEFAULT NULL,
  `note` varchar(255) DEFAULT NULL,
  `tle` text DEFAULT NULL,
  `OBJNUM` varchar(8) DEFAULT NULL,
  `OBJECT_NAME` varchar(255) DEFAULT NULL,
  `OBJECT_ID` varchar(20) DEFAULT NULL,
  `EPOCH` varchar(50) DEFAULT NULL,
  `MEAN_MOTION` double DEFAULT NULL,
  `ECCENTRICITY` double DEFAULT NULL,
  `INCLINATION` double DEFAULT NULL,
  `RA_OF_ASC_NODE` double DEFAULT NULL,
  `ARG_OF_PERICENTER` double DEFAULT NULL,
  `MEAN_ANOMALY` double DEFAULT NULL,
  `NORAD_CAT_ID` int(11) DEFAULT NULL,
  `REV_AT_EPOCH` int(11) DEFAULT NULL,
  `BSTAR` double DEFAULT NULL,
  `MEAN_MOTION_DDOT` double DEFAULT NULL,
  `PERIOD` double DEFAULT NULL,
  `APOAPSIS` double DEFAULT NULL,
  `PERIAPSIS` double DEFAULT NULL,
  `COUNTRY_CODE` varchar(10) DEFAULT NULL,
  `SITE` varchar(10) DEFAULT NULL,
  `DECAY_DATE` varchar(50) DEFAULT NULL,
  `FILE` int(11) DEFAULT NULL,
  `GP_ID` bigint(20) DEFAULT NULL,
  `EPHEMERIS_TYPE` tinyint(4) DEFAULT NULL,
  `CLASSIFICATION_TYPE` char(1) DEFAULT NULL,
  `ELEMENT_SET_NO` smallint(6) DEFAULT NULL,
  `MEAN_MOTION_DOT` double DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `users` (
  `email` varchar(30) NOT NULL,
  `password` varchar(255) DEFAULT NULL,
  `expiry_time` datetime DEFAULT NULL,
  `sessionId` varchar(256) DEFAULT NULL,
  UNIQUE KEY `email` (`email`),
  UNIQUE KEY `sessionId` (`sessionId`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
