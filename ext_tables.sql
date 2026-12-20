#
# Publications of TYPO3 records to Fortlet targets: one row per record and target.
# Not edited in the backend (no TCA).
#
CREATE TABLE tx_fortletpublisher_publication (
	uid int(11) unsigned NOT NULL auto_increment,
	source_table varchar(64) DEFAULT '' NOT NULL,
	source_uid int(11) unsigned DEFAULT '0' NOT NULL,
	source_language int(11) DEFAULT '0' NOT NULL,
	site varchar(255) DEFAULT '' NOT NULL,
	target varchar(64) DEFAULT '' NOT NULL,
	fortlet_id varchar(36) DEFAULT '' NOT NULL,
	kind varchar(8) DEFAULT '' NOT NULL,
	published_at int(11) unsigned DEFAULT '0' NOT NULL,
	checksum varchar(64) DEFAULT '' NOT NULL,
	failed_at int(11) unsigned DEFAULT '0' NOT NULL,
	failure_kind varchar(32) DEFAULT '' NOT NULL,
	failure_message text,
	waits_until int(11) unsigned DEFAULT '0' NOT NULL,

	PRIMARY KEY (uid),
	UNIQUE KEY source_target (source_table, source_uid, target),
	KEY fortlet_id (fortlet_id, target),
	KEY site_target (site, target),
	KEY target_waits (target, waits_until)
);
