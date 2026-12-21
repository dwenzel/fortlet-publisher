CREATE TABLE tt_content (
	tx_test_parent int(11) DEFAULT '0' NOT NULL,
	tx_test_panels int(11) DEFAULT '0' NOT NULL,
	tx_test_contacts text,
	tx_test_entries text,
	tx_test_hide_image smallint(5) unsigned DEFAULT '0' NOT NULL,
	tx_test_hide_text smallint(5) unsigned DEFAULT '0' NOT NULL
);

CREATE TABLE pages (
	tx_test_start_date int(11) DEFAULT '0' NOT NULL,
	tx_test_start_time int(11) DEFAULT '0' NOT NULL,
	tx_test_end_date int(11) DEFAULT '0' NOT NULL,
	tx_test_end_time int(11) DEFAULT '0' NOT NULL
);

CREATE TABLE tx_fortlettest_panel (
	parent_uid int(11) DEFAULT '0' NOT NULL,
	title varchar(255) DEFAULT '' NOT NULL,
	body text
);

CREATE TABLE tx_fortlettest_contact (
	name varchar(255) DEFAULT '' NOT NULL,
	email varchar(255) DEFAULT '' NOT NULL,
	photo int(11) unsigned DEFAULT '0' NOT NULL,
	starttime int(11) unsigned DEFAULT '0' NOT NULL,
	endtime int(11) unsigned DEFAULT '0' NOT NULL
);
