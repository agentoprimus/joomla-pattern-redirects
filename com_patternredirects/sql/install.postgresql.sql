CREATE TABLE IF NOT EXISTS "#__patternredirects_rules" (
  "id" serial NOT NULL,
  "type" varchar(10) NOT NULL DEFAULT 'exact',
  "source" varchar(2048) NOT NULL,
  "source_key" varchar(32) NOT NULL DEFAULT '',
  "target" varchar(2048) NOT NULL DEFAULT '',
  "code" smallint NOT NULL DEFAULT 301,
  "always" smallint NOT NULL DEFAULT 0,
  "with_query" smallint NOT NULL DEFAULT 0,
  "comment" varchar(255) NOT NULL DEFAULT '',
  "published" smallint NOT NULL DEFAULT 0,
  "ordering" integer NOT NULL DEFAULT 0,
  "hits" integer NOT NULL DEFAULT 0,
  "last_hit" timestamp without time zone NULL DEFAULT NULL,
  "created" timestamp without time zone NOT NULL,
  PRIMARY KEY ("id")
);
CREATE INDEX IF NOT EXISTS "#__patternredirects_rules_idx_source_key" ON "#__patternredirects_rules" ("source_key");
CREATE INDEX IF NOT EXISTS "#__patternredirects_rules_idx_use" ON "#__patternredirects_rules" ("published", "always", "type");
