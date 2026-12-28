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
	failure_violations text,
	waits_until int(11) unsigned DEFAULT '0' NOT NULL,
	confirmed_at int(11) unsigned DEFAULT '0' NOT NULL,
	items_recorded smallint(5) unsigned DEFAULT '0' NOT NULL,

	PRIMARY KEY (uid),
	UNIQUE KEY source_target (source_table, source_uid, target),
	KEY fortlet_id (fortlet_id, target),
	KEY site_target (site, target),
	KEY target_waits (target, waits_until)
);

#
# The files and file reference fields a publication's data used: one row per file
# (file > 0) or per field (ref_table, ref_uid, ref_field).
#
CREATE TABLE tx_fortletpublisher_file_usage (
	uid int(11) unsigned NOT NULL auto_increment,
	publication int(11) unsigned DEFAULT '0' NOT NULL,
	file int(11) unsigned DEFAULT '0' NOT NULL,
	ref_table varchar(255) DEFAULT '' NOT NULL,
	ref_uid int(11) unsigned DEFAULT '0' NOT NULL,
	ref_field varchar(255) DEFAULT '' NOT NULL,

	PRIMARY KEY (uid),
	KEY publication (publication),
	KEY file (file),
	KEY reference_field (ref_table(64), ref_uid, ref_field(64))
);

#
# The independent items a published page refers to on a target: one row per page publication
# and item. Pages whose publication has items_recorded = 0 were published before the items were
# recorded.
#
CREATE TABLE tx_fortletpublisher_item_usage (
	uid int(11) unsigned NOT NULL auto_increment,
	target varchar(64) DEFAULT '' NOT NULL,
	page_publication int(11) unsigned DEFAULT '0' NOT NULL,
	item_table varchar(64) DEFAULT '' NOT NULL,
	item_uid int(11) unsigned DEFAULT '0' NOT NULL,

	PRIMARY KEY (uid),
	KEY item (target, item_table, item_uid),
	KEY page_publication (page_publication)
);

CREATE TABLE tx_fortletpublisher_job (
	uid int(11) unsigned NOT NULL auto_increment,
	site varchar(255) DEFAULT '' NOT NULL,
	target varchar(64) DEFAULT '' NOT NULL,
	page int(11) unsigned DEFAULT '0' NOT NULL,
	depth int(11) unsigned DEFAULT '0' NOT NULL,
	action varchar(16) DEFAULT '' NOT NULL,
	be_user int(11) unsigned DEFAULT '0' NOT NULL,
	created_at int(11) unsigned DEFAULT '0' NOT NULL,
	finished_at int(11) unsigned DEFAULT '0' NOT NULL,
	cancelled_at int(11) unsigned DEFAULT '0' NOT NULL,
	total int(11) unsigned DEFAULT '0' NOT NULL,
	selection smallint(5) unsigned DEFAULT '0' NOT NULL,

	PRIMARY KEY (uid),
	KEY site_target (site, target),
	KEY finished (finished_at)
);

CREATE TABLE tx_fortletpublisher_job_entry (
	uid int(11) unsigned NOT NULL auto_increment,
	job int(11) unsigned DEFAULT '0' NOT NULL,
	site varchar(255) DEFAULT '' NOT NULL,
	target varchar(64) DEFAULT '' NOT NULL,
	page int(11) unsigned DEFAULT '0' NOT NULL,
	source_table varchar(64) DEFAULT '' NOT NULL,
	source_uid int(11) unsigned DEFAULT '0' NOT NULL,
	level int(11) DEFAULT '0' NOT NULL,
	action varchar(16) DEFAULT '' NOT NULL,
	state varchar(16) DEFAULT '' NOT NULL,
	reason text,
	changed_at int(11) unsigned DEFAULT '0' NOT NULL,

	PRIMARY KEY (uid),
	KEY target_state_page (target, state, page),
	KEY job_state (job, state)
);
