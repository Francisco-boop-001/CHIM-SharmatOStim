CREATE TABLE IF NOT EXISTS scenes (
    scene_id TEXT PRIMARY KEY,
    scene_id_lower TEXT NOT NULL,
    name TEXT NOT NULL DEFAULT '',
    modpack TEXT NOT NULL DEFAULT '',
    furniture TEXT NOT NULL DEFAULT '',
    actor_count INTEGER NOT NULL DEFAULT 0,
    actions_json JSONB NOT NULL DEFAULT '[]'::jsonb,
    tags_json JSONB NOT NULL DEFAULT '[]'::jsonb,
    actors_json JSONB NOT NULL DEFAULT '[]'::jsonb,
    description TEXT NOT NULL DEFAULT '',
    source TEXT NOT NULL DEFAULT 'custom',
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS idx_scenes_id_lower ON scenes (scene_id_lower);
CREATE INDEX IF NOT EXISTS idx_scenes_modpack ON scenes (modpack);
CREATE INDEX IF NOT EXISTS idx_scenes_source ON scenes (source);
