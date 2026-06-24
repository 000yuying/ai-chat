#!/bin/bash
# 由 postgres-init 機制在容器首次啟動時執行（以 superuser 身份）
# 目的：建立 app_user，授予 RLS runtime 所需的最小權限
set -e

psql -v ON_ERROR_STOP=1 --username "$POSTGRES_USER" --dbname "$POSTGRES_DB" <<-EOSQL
    -- 若 app_user 已存在則跳過（idempotent）
    DO \$\$
    BEGIN
        IF NOT EXISTS (SELECT FROM pg_catalog.pg_roles WHERE rolname = 'app_user') THEN
            CREATE ROLE app_user WITH LOGIN PASSWORD '${APP_USER_PASSWORD}';
        END IF;
    END
    \$\$;

    -- 授予 schema 存取
    GRANT USAGE ON SCHEMA public TO app_user;

    -- 允許 app_user 查詢、寫入所有現有與未來資料表
    GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA public TO app_user;
    ALTER DEFAULT PRIVILEGES IN SCHEMA public
        GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO app_user;

    -- sequence（auto-increment / UUID 生成）
    GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO app_user;
    ALTER DEFAULT PRIVILEGES IN SCHEMA public
        GRANT USAGE, SELECT ON SEQUENCES TO app_user;

    -- pgvector extension（若尚未建立）
    CREATE EXTENSION IF NOT EXISTS vector;

    RAISE NOTICE 'app_user 已初始化完成';
EOSQL
