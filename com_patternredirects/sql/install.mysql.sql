CREATE TABLE IF NOT EXISTS `#__patternredirects_rules` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `type` varchar(10) NOT NULL DEFAULT 'exact',
  `source` varchar(2048) NOT NULL,
  `source_key` char(32) NOT NULL DEFAULT '',
  `target` varchar(2048) NOT NULL DEFAULT '',
  `code` smallint NOT NULL DEFAULT 301,
  `always` tinyint NOT NULL DEFAULT 0,
  `with_query` tinyint NOT NULL DEFAULT 0,
  `comment` varchar(255) NOT NULL DEFAULT '',
  `published` tinyint NOT NULL DEFAULT 0,
  `ordering` int NOT NULL DEFAULT 0,
  `hits` int unsigned NOT NULL DEFAULT 0,
  `last_hit` datetime NULL DEFAULT NULL,
  `created` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_source_key` (`source_key`),
  KEY `idx_use` (`published`, `always`, `type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;
