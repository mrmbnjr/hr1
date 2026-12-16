ALTER TABLE job_postings
    ADD INDEX idx_job_postings_position (position_id),
    DROP INDEX uq_job_postings_position;
