CREATE TABLE personal_chart_annotations (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    service_id BIGINT UNSIGNED NOT NULL,
    service_item_id BIGINT UNSIGNED NOT NULL,
    chart_revision VARCHAR(64) NOT NULL DEFAULT '',
    section_key VARCHAR(200) NOT NULL DEFAULT '',
    note VARCHAR(4000) NOT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY personal_chart_annotation_uq (user_id, service_id, service_item_id),
    KEY personal_chart_annotation_review_idx (service_id, service_item_id, chart_revision),
    CONSTRAINT personal_chart_annotation_user_fk FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT personal_chart_annotation_service_fk FOREIGN KEY (service_id) REFERENCES services (id) ON DELETE CASCADE,
    CONSTRAINT personal_chart_annotation_item_fk FOREIGN KEY (service_item_id) REFERENCES service_items (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
