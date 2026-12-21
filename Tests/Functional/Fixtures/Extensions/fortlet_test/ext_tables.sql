CREATE TABLE tt_content (
	tx_test_parent int(11) DEFAULT '0' NOT NULL,
	tx_test_panels int(11) DEFAULT '0' NOT NULL,
	tx_test_contacts text,
	tx_test_entries text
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
