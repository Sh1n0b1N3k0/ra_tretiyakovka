-- enplus.booking module — table installation
-- Generated: 2026-12-16
-- Platform: MySQL 8.0+ InnoDB, charset utf8mb4

CREATE TABLE IF NOT EXISTS b_enplus_booking (
    ID            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    USER_ID       INT UNSIGNED NOT NULL COMMENT 'Initiator (who created)',
    OWNER_ID      INT UNSIGNED NOT NULL COMMENT 'Owner (who gets cards); = USER_ID for self-booking',
    DATE_FROM     DATE         NOT NULL COMMENT 'Booking start date',
    DATE_TO       DATE         NOT NULL COMMENT 'Booking end date',
    RETURN_DATE   DATE         NOT NULL COMMENT 'Calculated return deadline (C-01..C-03)',
    CARD_QTY      TINYINT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'Number of cards (1..6)',
    STATUS        ENUM('new','issued','closed','cancelled','overdue','archived') NOT NULL DEFAULT 'new',
    ISSUED_AT     DATETIME     NULL     COMMENT 'Issue datetime (MSK)',
    RETURNED_AT   DATETIME     NULL     COMMENT 'Return datetime (MSK)',
    IS_OVERDUE    CHAR(1)      NOT NULL DEFAULT 'N' COMMENT 'Y = overdue (BP-112)',
    NOTIF_T01_DATE DATE        NULL     COMMENT 'Last T-01 sent date',
    NOTIF_T02_DATE DATE        NULL     COMMENT 'Last T-02 sent date',
    NOTIF_T03_DATE DATE        NULL     COMMENT 'Last T-03 sent date',
    NOTIF_T03_SCHEDULED_DATE DATE NULL  COMMENT 'Scheduled T-03 notification date',
    RESERVED_DATES TEXT        NULL     COMMENT 'JSON array of reserved dates',
    CREATED_AT    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UPDATED_AT    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (ID),
    INDEX idx_user     (USER_ID),
    INDEX idx_owner    (OWNER_ID),
    INDEX idx_status   (STATUS),
    INDEX idx_dates    (DATE_FROM, DATE_TO),
    INDEX idx_return   (RETURN_DATE, STATUS),
    INDEX idx_overdue  (IS_OVERDUE, STATUS),
    INDEX idx_created  (CREATED_AT)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Promo card bookings';

CREATE TABLE IF NOT EXISTS b_enplus_card_stock (
    ID         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    STOCK_DATE DATE         NOT NULL COMMENT 'Date (one row per date)',
    TOTAL      TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Total cards',
    RESERVED   TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Reserved by active bookings',
    AVAILABLE  TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Available = TOTAL - RESERVED',
    UPDATED_AT DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (ID),
    UNIQUE KEY uq_date (STOCK_DATE),
    INDEX idx_avail (STOCK_DATE, AVAILABLE)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Card stock by date. Invariant: AVAILABLE = TOTAL - RESERVED';

CREATE TABLE IF NOT EXISTS b_enplus_closed_date (
    ID          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    CLOSED_DATE DATE         NOT NULL COMMENT 'Non-working date',
    SOURCE      ENUM('manual','import') NOT NULL DEFAULT 'manual',
    NOTE        VARCHAR(255) NULL,
    CREATED_AT  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (ID),
    UNIQUE KEY uq_closed_date (CLOSED_DATE)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Museum closed/non-working dates';

CREATE TABLE IF NOT EXISTS b_enplus_access_log (
    ID         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    USER_ID    INT UNSIGNED    NOT NULL,
    ENDPOINT   VARCHAR(255)    NOT NULL,
    LOG_TIME   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    IP         VARCHAR(45)     NULL,
    USER_AGENT VARCHAR(512)    NULL,
    PRIMARY KEY (ID),
    INDEX idx_user (USER_ID),
    INDEX idx_time (LOG_TIME)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Unauthorized access log';

-- Phase 2: event log (insert-only)
CREATE TABLE IF NOT EXISTS b_enplus_event_log (
    ID          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    TIMESTAMP   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'MSK time',
    ACTOR_ID    INT UNSIGNED    NOT NULL,
    ACTOR_ROLE  ENUM('R1','R2','system') NOT NULL,
    ENTITY_TYPE ENUM('booking','stock') NOT NULL,
    ENTITY_ID   INT UNSIGNED    NOT NULL,
    OPERATION   VARCHAR(32)     NOT NULL,
    OLD_DATA    JSON            NULL,
    NEW_DATA    JSON            NULL,
    PRIMARY KEY (ID),
    INDEX idx_entity  (ENTITY_TYPE, ENTITY_ID),
    INDEX idx_actor   (ACTOR_ID),
    INDEX idx_time    (TIMESTAMP),
    INDEX idx_op      (OPERATION)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Audit event log (insert-only)';
