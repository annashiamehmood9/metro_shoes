-- Metro Shoes database: tables and sample catalogue.
-- The application creates this automatically on its first visit, so importing this file is optional.
-- To import: phpMyAdmin > Import > choose this file > Go.

CREATE DATABASE IF NOT EXISTS `metro_shoes` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `metro_shoes`;

/*M!999999\- enable the sandbox mode */ 

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;
DROP TABLE IF EXISTS `addresses`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `addresses` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `line1` varchar(200) NOT NULL,
  `city` varchar(100) NOT NULL,
  `province` varchar(60) DEFAULT NULL,
  `postcode` varchar(10) DEFAULT NULL,
  `country` varchar(40) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `addresses_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `addresses` WRITE;
/*!40000 ALTER TABLE `addresses` DISABLE KEYS */;
/*!40000 ALTER TABLE `addresses` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `carts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `carts` (
  `user_id` int(11) NOT NULL,
  `data` text NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`user_id`),
  CONSTRAINT `carts_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `carts` WRITE;
/*!40000 ALTER TABLE `carts` DISABLE KEYS */;
/*!40000 ALTER TABLE `carts` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `categories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `categories` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(50) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `categories` WRITE;
/*!40000 ALTER TABLE `categories` DISABLE KEYS */;
INSERT INTO `categories` VALUES
(3,'Accessories'),
(2,'Handbags'),
(1,'Shoes');
/*!40000 ALTER TABLE `categories` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `contact_attempts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `contact_attempts` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_id` int(11) NOT NULL,
  `created_at` datetime NOT NULL,
  `method` varchar(10) NOT NULL,
  `outcome` varchar(30) NOT NULL,
  `notes` varchar(500) DEFAULT NULL,
  `staff` varchar(190) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `order_id` (`order_id`),
  CONSTRAINT `contact_attempts_ibfk_1` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `contact_attempts` WRITE;
/*!40000 ALTER TABLE `contact_attempts` DISABLE KEYS */;
/*!40000 ALTER TABLE `contact_attempts` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `error_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `error_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `created_at` datetime NOT NULL,
  `level` varchar(10) NOT NULL,
  `route` varchar(255) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `message` text NOT NULL,
  `trace` text DEFAULT NULL,
  `context` text DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `error_log` WRITE;
/*!40000 ALTER TABLE `error_log` DISABLE KEYS */;
/*!40000 ALTER TABLE `error_log` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `notifications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `notifications` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) DEFAULT NULL,
  `channel` varchar(10) NOT NULL,
  `message` varchar(500) NOT NULL,
  `created_at` datetime NOT NULL,
  `audience` varchar(10) NOT NULL DEFAULT 'customer',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `notifications` WRITE;
/*!40000 ALTER TABLE `notifications` DISABLE KEYS */;
/*!40000 ALTER TABLE `notifications` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `order_counters`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `order_counters` (
  `day` char(8) NOT NULL,
  `last_no` int(11) NOT NULL,
  PRIMARY KEY (`day`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `order_counters` WRITE;
/*!40000 ALTER TABLE `order_counters` DISABLE KEYS */;
/*!40000 ALTER TABLE `order_counters` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `order_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `order_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_id` int(11) NOT NULL,
  `variant_id` int(11) NOT NULL,
  `name` varchar(160) NOT NULL,
  `qty` int(11) NOT NULL,
  `unit_price` bigint(20) NOT NULL,
  `is_sale` tinyint(1) NOT NULL,
  `category` varchar(50) NOT NULL,
  `picked` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `order_id` (`order_id`),
  KEY `variant_id` (`variant_id`),
  CONSTRAINT `order_items_ibfk_1` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`),
  CONSTRAINT `order_items_ibfk_2` FOREIGN KEY (`variant_id`) REFERENCES `variants` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `order_items` WRITE;
/*!40000 ALTER TABLE `order_items` DISABLE KEYS */;
/*!40000 ALTER TABLE `order_items` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `order_status_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `order_status_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_id` int(11) NOT NULL,
  `status` varchar(30) NOT NULL,
  `staff` varchar(190) NOT NULL,
  `created_at` datetime NOT NULL,
  `note` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `order_id` (`order_id`),
  CONSTRAINT `order_status_log_ibfk_1` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `order_status_log` WRITE;
/*!40000 ALTER TABLE `order_status_log` DISABLE KEYS */;
/*!40000 ALTER TABLE `order_status_log` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `orders`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `orders` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_no` varchar(20) NOT NULL,
  `user_id` int(11) NOT NULL,
  `region` char(2) NOT NULL,
  `currency` char(3) NOT NULL,
  `fx_rate_h` int(11) NOT NULL,
  `status` varchar(30) NOT NULL,
  `payment_method` varchar(10) NOT NULL,
  `payment_token` varchar(64) DEFAULT NULL,
  `card_last4` char(4) DEFAULT NULL,
  `promo_code` varchar(20) DEFAULT NULL,
  `address` varchar(400) NOT NULL,
  `goods` bigint(20) NOT NULL,
  `discounts` bigint(20) NOT NULL,
  `delivery` bigint(20) NOT NULL,
  `cod_fee` bigint(20) NOT NULL DEFAULT 0,
  `total` bigint(20) NOT NULL,
  `tax` bigint(20) NOT NULL,
  `courier` varchar(60) DEFAULT NULL,
  `tracking_no` varchar(60) DEFAULT NULL,
  `failed_attempts` int(11) NOT NULL DEFAULT 0,
  `placed_at` datetime NOT NULL,
  `confirmed_at` datetime DEFAULT NULL,
  `paid_at` datetime DEFAULT NULL,
  `delivered_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `order_no` (`order_no`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `orders_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `orders` WRITE;
/*!40000 ALTER TABLE `orders` DISABLE KEYS */;
/*!40000 ALTER TABLE `orders` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `products`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `products` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `code` varchar(20) NOT NULL,
  `name` varchar(120) NOT NULL,
  `subcategory_id` int(11) NOT NULL,
  `description` text DEFAULT NULL,
  `image` varchar(120) DEFAULT NULL,
  `price_paisa` bigint(20) NOT NULL,
  `sale_price_paisa` bigint(20) DEFAULT NULL,
  `colour_family` varchar(40) DEFAULT NULL,
  `hidden` tinyint(1) NOT NULL DEFAULT 0,
  `discontinued` tinyint(1) NOT NULL DEFAULT 0,
  `pierced` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`),
  KEY `subcategory_id` (`subcategory_id`),
  CONSTRAINT `products_ibfk_1` FOREIGN KEY (`subcategory_id`) REFERENCES `subcategories` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=14 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `products` WRITE;
/*!40000 ALTER TABLE `products` DISABLE KEYS */;
INSERT INTO `products` VALUES
(1,'SH-HEEL-01','Block Heels',1,'Block Heels from the Metro Shoes heels range.','sh-heel-01.jpg',850000,NULL,'Black',0,0,0,'2026-11-20 15:44:20'),
(2,'SH-BOOT-01','Ankle Boots',5,'Ankle Boots from the Metro Shoes boots range.','sh-boot-01.jpg',1500000,NULL,'Brown',0,0,0,'2026-11-21 15:44:20'),
(3,'SH-FLAT-01','Ballet Flats',2,'Ballet Flats from the Metro Shoes flats range.','sh-flat-01.jpg',420000,NULL,'Neutral',0,0,0,'2026-11-22 15:44:20'),
(4,'SH-SNKR-01','Court Sneakers',4,'Court Sneakers from the Metro Shoes sneakers range.','sh-snkr-01.jpg',680000,540000,'White',0,0,0,'2026-11-23 15:44:20'),
(5,'SH-BRID-01','Embellished Bridal Khussa',6,'Embellished Bridal Khussa from the Metro Shoes bridal/formal range.','sh-brid-01.jpg',1850000,NULL,'Gold',0,0,0,'2026-11-24 15:44:20'),
(6,'SH-SAND-01','Strappy Sandals',3,'Strappy Sandals from the Metro Shoes sandals range.','sh-sand-01.jpg',390000,NULL,'Brown',0,0,0,'2026-11-25 15:44:20'),
(7,'HB-TOTE-01','Leather Tote',7,'Leather Tote from the Metro Shoes tote range.','hb-tote-01.jpg',1200000,NULL,'Brown',0,0,0,'2026-11-26 15:44:20'),
(8,'HB-CLUT-01','Clutch Bag',8,'Clutch Bag from the Metro Shoes clutch range.','hb-clut-01.jpg',900000,NULL,'Black',0,0,0,'2026-11-27 15:44:20'),
(9,'HB-CROS-01','Crossbody Bag',10,'Crossbody Bag from the Metro Shoes crossbody range.','hb-cros-01.jpg',750000,NULL,'Brown',0,0,0,'2026-11-28 15:44:20'),
(10,'AC-SCRF-01','Printed Scarf',15,'Printed Scarf from the Metro Shoes scarves range.','ac-scrf-01.jpg',200000,120000,'Multi',0,0,0,'2026-11-29 15:44:20'),
(11,'AC-BELT-01','Leather Belt',13,'Leather Belt from the Metro Shoes belts range.','ac-belt-01.jpg',250000,NULL,'Brown',0,0,0,'2026-11-30 15:44:20'),
(12,'AC-JEWL-01','Pearl Drop Earrings',16,'Pearl Drop Earrings from the Metro Shoes jewellery range.','ac-jewl-01.jpg',180000,NULL,'White',0,0,1,'2026-12-01 15:44:20'),
(13,'AC-WALL-01','Zip Wallet',12,'Zip Wallet from the Metro Shoes wallets range.','ac-wall-01.jpg',290000,NULL,'Black',0,0,0,'2026-12-02 15:44:20');
/*!40000 ALTER TABLE `products` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `promo_codes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `promo_codes` (
  `code` varchar(20) NOT NULL,
  `kind` varchar(10) NOT NULL,
  `value` bigint(20) NOT NULL,
  `starts` date NOT NULL,
  `ends` date NOT NULL,
  `min_spend_paisa` bigint(20) NOT NULL DEFAULT 0,
  `total_limit` int(11) DEFAULT NULL,
  `per_customer` int(11) DEFAULT NULL,
  `used` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `promo_codes` WRITE;
/*!40000 ALTER TABLE `promo_codes` DISABLE KEYS */;
INSERT INTO `promo_codes` VALUES
('EID500','fixed',50000,'2026-11-28','2026-12-23',500000,200,2,0),
('SUMMER24','percent',15,'2024-06-01','2024-08-31',0,100,1,0),
('WELCOME10','percent',10,'2026-11-23','2027-02-01',300000,500,1,0);
/*!40000 ALTER TABLE `promo_codes` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `return_requests`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `return_requests` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_id` int(11) NOT NULL,
  `item_id` int(11) NOT NULL,
  `reason` varchar(300) NOT NULL,
  `status` varchar(20) NOT NULL,
  `item_condition` varchar(30) DEFAULT NULL,
  `refund_type` varchar(40) NOT NULL,
  `refund_delivery` tinyint(1) NOT NULL DEFAULT 0,
  `requested_at` datetime NOT NULL,
  `received_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `item_id` (`item_id`),
  KEY `order_id` (`order_id`),
  CONSTRAINT `return_requests_ibfk_1` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`),
  CONSTRAINT `return_requests_ibfk_2` FOREIGN KEY (`item_id`) REFERENCES `order_items` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `return_requests` WRITE;
/*!40000 ALTER TABLE `return_requests` DISABLE KEYS */;
/*!40000 ALTER TABLE `return_requests` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `settings` (
  `setting_key` varchar(50) NOT NULL,
  `setting_value` varchar(255) NOT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `settings` WRITE;
/*!40000 ALTER TABLE `settings` DISABLE KEYS */;
INSERT INTO `settings` VALUES
('bundle_pct','10','2026-12-03 15:44:20'),
('cod_fee','100.00','2026-12-03 15:44:20'),
('cod_limit','50000.00','2026-12-03 15:44:20'),
('discount_cap_pct','30','2026-12-03 15:44:20'),
('fx_fetched_at','2026-12-03 15:44:20','2026-12-03 15:44:20'),
('fx_margin','1.02','2026-12-03 15:44:20'),
('fx_rate','375.00','2026-12-03 15:44:20'),
('fx_source','seed','2026-12-03 15:44:20'),
('low_stock','5','2026-12-03 15:44:20'),
('tax_pk','18','2026-12-03 15:44:20'),
('tax_uk','20','2026-12-03 15:44:20');
/*!40000 ALTER TABLE `settings` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `stock_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `stock_history` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `variant_id` int(11) NOT NULL,
  `created_at` datetime NOT NULL,
  `actor` varchar(190) NOT NULL,
  `event` varchar(60) NOT NULL,
  `on_hand_change` int(11) NOT NULL,
  `reserved_change` int(11) NOT NULL,
  `reason` varchar(255) DEFAULT NULL,
  `order_no` varchar(20) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `variant_id` (`variant_id`),
  CONSTRAINT `stock_history_ibfk_1` FOREIGN KEY (`variant_id`) REFERENCES `variants` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=21 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `stock_history` WRITE;
/*!40000 ALTER TABLE `stock_history` DISABLE KEYS */;
INSERT INTO `stock_history` VALUES
(1,1,'2026-12-03 15:44:20','system','Opening stock',6,0,'Initial stock count',NULL),
(2,2,'2026-12-03 15:44:20','system','Opening stock',3,0,'Initial stock count',NULL),
(3,3,'2026-12-03 15:44:20','system','Opening stock',0,0,'Initial stock count',NULL),
(4,4,'2026-12-03 15:44:20','system','Opening stock',4,0,'Initial stock count',NULL),
(5,5,'2026-12-03 15:44:20','system','Opening stock',8,0,'Initial stock count',NULL),
(6,6,'2026-12-03 15:44:20','system','Opening stock',10,0,'Initial stock count',NULL),
(7,7,'2026-12-03 15:44:20','system','Opening stock',12,0,'Initial stock count',NULL),
(8,8,'2026-12-03 15:44:20','system','Opening stock',7,0,'Initial stock count',NULL),
(9,9,'2026-12-03 15:44:20','system','Opening stock',2,0,'Initial stock count',NULL),
(10,10,'2026-12-03 15:44:20','system','Opening stock',3,0,'Initial stock count',NULL),
(11,11,'2026-12-03 15:44:20','system','Opening stock',9,0,'Initial stock count',NULL),
(12,12,'2026-12-03 15:44:20','system','Opening stock',5,0,'Initial stock count',NULL),
(13,13,'2026-12-03 15:44:20','system','Opening stock',4,0,'Initial stock count',NULL),
(14,14,'2026-12-03 15:44:20','system','Opening stock',6,0,'Initial stock count',NULL),
(15,15,'2026-12-03 15:44:20','system','Opening stock',8,0,'Initial stock count',NULL),
(16,16,'2026-12-03 15:44:20','system','Opening stock',15,0,'Initial stock count',NULL),
(17,17,'2026-12-03 15:44:20','system','Opening stock',6,0,'Initial stock count',NULL),
(18,18,'2026-12-03 15:44:20','system','Opening stock',1,0,'Initial stock count',NULL),
(19,19,'2026-12-03 15:44:20','system','Opening stock',10,0,'Initial stock count',NULL),
(20,20,'2026-12-03 15:44:20','system','Opening stock',11,0,'Initial stock count',NULL);
/*!40000 ALTER TABLE `stock_history` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `subcategories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `subcategories` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `category_id` int(11) NOT NULL,
  `name` varchar(60) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `category_id` (`category_id`),
  CONSTRAINT `subcategories_ibfk_1` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=18 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `subcategories` WRITE;
/*!40000 ALTER TABLE `subcategories` DISABLE KEYS */;
INSERT INTO `subcategories` VALUES
(1,1,'Heels'),
(2,1,'Flats'),
(3,1,'Sandals'),
(4,1,'Sneakers'),
(5,1,'Boots'),
(6,1,'Bridal/formal'),
(7,2,'Tote'),
(8,2,'Clutch'),
(9,2,'Shoulder'),
(10,2,'Crossbody'),
(11,2,'Backpack'),
(12,3,'Wallets'),
(13,3,'Belts'),
(14,3,'Sunglasses'),
(15,3,'Scarves'),
(16,3,'Jewellery'),
(17,3,'Shoe care');
/*!40000 ALTER TABLE `subcategories` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `full_name` varchar(100) NOT NULL,
  `email` varchar(190) NOT NULL,
  `mobile` varchar(20) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `region` char(2) NOT NULL,
  `role` varchar(20) NOT NULL DEFAULT 'customer',
  `email_verified` tinyint(1) NOT NULL DEFAULT 0,
  `verify_token` varchar(64) DEFAULT NULL,
  `failed_logins` int(11) NOT NULL DEFAULT 0,
  `locked_until` datetime DEFAULT NULL,
  `reset_token` varchar(64) DEFAULT NULL,
  `reset_expires` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `users` WRITE;
/*!40000 ALTER TABLE `users` DISABLE KEYS */;
INSERT INTO `users` VALUES
(1,'Ayesha Khan','handler@metroshoes.pk','+923001234567','$2y$10$hm2xe9Q5iOyuqDtObumak./exjT2oD2WX0Mwmr//Ptb79602ReSeW','PK','handler',1,NULL,0,NULL,NULL,NULL,'2026-12-03 15:44:20'),
(2,'Bilal Ahmed','warehouse@metroshoes.pk','+923001234567','$2y$10$vaR3PEauNoeiKJ8a6Drfk.pwSxXUbK5SDUp/3EwKSCoiB38jtiwnC','PK','warehouse',1,NULL,0,NULL,NULL,NULL,'2026-12-03 15:44:20'),
(3,'Sara Malik','admin@metroshoes.pk','+923001234567','$2y$10$oYlbYBpUGG/VBPwMUTAx3uFEeLZ9URHYh0Om98yKH/jjaIMOtZd1e','PK','admin',1,NULL,0,NULL,NULL,NULL,'2026-12-03 15:44:20');
/*!40000 ALTER TABLE `users` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `variants`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `variants` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `product_id` int(11) NOT NULL,
  `sku` varchar(40) NOT NULL,
  `size` varchar(10) DEFAULT NULL,
  `colour` varchar(30) NOT NULL,
  `material` varchar(40) DEFAULT NULL,
  `on_hand` int(11) NOT NULL DEFAULT 0,
  `reserved` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `sku` (`sku`),
  KEY `product_id` (`product_id`),
  CONSTRAINT `variants_ibfk_1` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`),
  CONSTRAINT `chk_on_hand` CHECK (`on_hand` >= 0),
  CONSTRAINT `chk_reserved` CHECK (`reserved` >= 0)
) ENGINE=InnoDB AUTO_INCREMENT=21 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `variants` WRITE;
/*!40000 ALTER TABLE `variants` DISABLE KEYS */;
INSERT INTO `variants` VALUES
(1,1,'SH-HEEL-01-UK4-BLA','UK 4','Black',NULL,6,0),
(2,1,'SH-HEEL-01-UK5-BLA','UK 5','Black',NULL,3,0),
(3,1,'SH-HEEL-01-UK6-BLA','UK 6','Black',NULL,0,0),
(4,2,'SH-BOOT-01-UK5-TAN','UK 5','Tan',NULL,4,0),
(5,2,'SH-BOOT-01-UK6-TAN','UK 6','Tan',NULL,8,0),
(6,3,'SH-FLAT-01-UK4-NUD','UK 4','Nude',NULL,10,0),
(7,3,'SH-FLAT-01-UK5-NUD','UK 5','Nude',NULL,12,0),
(8,4,'SH-SNKR-01-UK5-WHI','UK 5','White',NULL,7,0),
(9,4,'SH-SNKR-01-UK6-WHI','UK 6','White',NULL,2,0),
(10,5,'SH-BRID-01-UK5-IVO','UK 5','Ivory',NULL,3,0),
(11,6,'SH-SAND-01-UK5-BRO','UK 5','Brown',NULL,9,0),
(12,7,'HB-TOTE-01-BRO',NULL,'Brown','Leather',5,0),
(13,7,'HB-TOTE-01-BLA',NULL,'Black','Leather',4,0),
(14,8,'HB-CLUT-01-BLA',NULL,'Black','Satin',6,0),
(15,9,'HB-CROS-01-TAN',NULL,'Tan','Faux leather',8,0),
(16,10,'AC-SCRF-01-MUL',NULL,'Multi',NULL,15,0),
(17,11,'AC-BELT-01-M-BRO','M','Brown',NULL,6,0),
(18,11,'AC-BELT-01-L-BRO','L','Brown',NULL,1,0),
(19,12,'AC-JEWL-01-PEA',NULL,'Pearl',NULL,10,0),
(20,13,'AC-WALL-01-BLA',NULL,'Black',NULL,11,0);
/*!40000 ALTER TABLE `variants` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `wishlist`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `wishlist` (
  `user_id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  PRIMARY KEY (`user_id`,`product_id`),
  KEY `product_id` (`product_id`),
  CONSTRAINT `wishlist_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`),
  CONSTRAINT `wishlist_ibfk_2` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `wishlist` WRITE;
/*!40000 ALTER TABLE `wishlist` DISABLE KEYS */;
/*!40000 ALTER TABLE `wishlist` ENABLE KEYS */;
UNLOCK TABLES;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

