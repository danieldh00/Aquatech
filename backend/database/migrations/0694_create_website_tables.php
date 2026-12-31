<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Content, images, settings and figures of aquatechservice.nl (Melding: TAK-0635, ADR 0196). `old_id` is the number of the row on the
 * website it was taken over from; it is empty for what is made in the Hub. Only adds, so the previous version still runs.
 */
return new class extends Migration
{
    /** Children after their parents. */
    private const array TABLES = [
        'site_pages', 'site_page_layouts', 'site_services', 'site_service_photos', 'site_projects', 'site_project_photos', 'site_steps', 'site_reviews',
        'site_files', 'site_lighter_photos', 'site_settings', 'site_page_views', 'site_cookie_answers', 'site_contact_clicks', 'site_clarity_days',
    ];

    public function up(): void
    {
        Schema::create('site_pages', function (Blueprint $table) {
            $this->start($table, 'site_pages');
            $table->string('name');
            $table->string('meta_title')->nullable();
            $this->meta($table);
            foreach (['title', 'title2', 'title3'] as $column) {
                $table->string($column)->nullable();
            }
            $this->texts($table);
            foreach (range(1, 6) as $number) {
                $table->string("image{$number}")->nullable();
            }
            $table->boolean('is_draft')->default(false);
            $table->boolean('on_sitemap')->nullable();
            $this->times($table);
            $table->index(['tenant_id', 'name']);
        });
        DB::statement('ALTER TABLE site_pages ADD CONSTRAINT site_pages_only_drafts_deleted CHECK (deleted_at IS NULL OR is_draft)');

        Schema::create('site_page_layouts', function (Blueprint $table) {
            $this->start($table, 'site_page_layouts');
            $table->foreignUuid('page_id')->constrained('site_pages')->cascadeOnDelete();
            $table->jsonb('draft')->nullable();
            $table->jsonb('published')->nullable();
            $table->jsonb('previous')->nullable();
            $table->boolean('live')->default(false);
            $table->unsignedBigInteger('version');
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('published_at')->nullable();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'page_id']);
        });

        Schema::create('site_services', function (Blueprint $table) {
            $this->start($table, 'site_services');
            $this->meta($table);
            $table->string('title');
            $table->string('slug');
            $table->string('intro')->nullable();
            $this->texts($table);
            foreach (['image', 'image2', 'image3', 'image4'] as $column) {
                $table->string($column)->nullable();
            }
            $this->times($table);
        });

        Schema::create('site_service_photos', function (Blueprint $table) {
            $this->start($table, 'site_service_photos');
            $table->foreignUuid('service_id')->constrained('site_services')->cascadeOnDelete();
            $table->string('image');
            $this->times($table);
            $table->index(['tenant_id', 'service_id']);
        });

        Schema::create('site_projects', function (Blueprint $table) {
            $this->start($table, 'site_projects');
            $this->meta($table);
            $table->string('title');
            $table->string('slug');
            foreach (['author', 'intro', 'place'] as $column) {
                $table->string($column)->nullable();
            }
            $this->texts($table);
            $table->string('image')->nullable();
            $this->times($table);
        });

        Schema::create('site_project_photos', function (Blueprint $table) {
            $this->start($table, 'site_project_photos');
            $table->foreignUuid('project_id')->constrained('site_projects')->cascadeOnDelete();
            $table->string('image');
            $table->text('text')->nullable();
            $this->times($table);
            $table->index(['tenant_id', 'project_id']);
        });

        Schema::create('site_steps', function (Blueprint $table) {
            $this->start($table, 'site_steps');
            $table->unsignedInteger('number');
            $table->string('title');
            $table->text('description')->nullable();
            $this->times($table);
        });

        Schema::create('site_reviews', function (Blueprint $table) {
            $this->start($table, 'site_reviews');
            $table->string('name');
            $table->text('text');
            $this->times($table);
        });

        // An archived service or project keeps its address without taking it.
        foreach (['site_services', 'site_projects'] as $name) {
            DB::statement("CREATE UNIQUE INDEX {$name}_slug_unique ON {$name} (tenant_id, slug) WHERE deleted_at IS NULL");
        }

        // Images anybody may see on the website, so not encrypted. Base64; never read `data` in a list.
        Schema::create('site_files', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->string('path');
            $table->string('mime', 30);
            $table->unsignedInteger('size_bytes');
            $table->char('content_hash', 64);
            $table->text('data');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'path']);
        });

        Schema::create('site_lighter_photos', function (Blueprint $table) {
            $this->start($table, 'site_lighter_photos');
            $table->string('heavy');
            $table->string('lighter');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'heavy']);
            $table->unique(['tenant_id', 'lighter']);
        });

        // A secret is encrypted with the key of this Hub.
        Schema::create('site_settings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->string('name', 60);
            $table->text('value');
            $table->boolean('secret')->default(false);
            $table->timestampsTz();
            $table->unique(['tenant_id', 'name']);
        });

        // Totals per day; nothing about a visitor.
        Schema::create('site_page_views', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->date('day');
            $table->string('path');
            $table->string('source', 20);
            $table->unsignedInteger('views');
            $table->unique(['tenant_id', 'day', 'path', 'source']);
        });
        foreach (['site_cookie_answers', 'site_contact_clicks'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->foreignUuid('tenant_id')->constrained('tenants');
                $table->date('day');
                $table->string('event', 10);
                $table->unsignedInteger('times');
                $table->unique(['tenant_id', 'day', 'event']);
            });
        }
        Schema::create('site_clarity_days', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->date('day');
            $table->string('path');
            $table->unsignedInteger('sessions');
            $table->double('scroll');
            foreach (['seconds', 'dead_clicks', 'rage_clicks', 'quick_backs', 'errors'] as $column) {
                $table->unsignedInteger($column);
            }
            $table->unique(['tenant_id', 'day', 'path']);
        });

        foreach (self::TABLES as $name) {
            DB::statement("ALTER TABLE {$name} ENABLE ROW LEVEL SECURITY");
            DB::statement("CREATE POLICY tenant_isolation ON {$name} USING (tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::uuid) WITH CHECK (tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::uuid)");
        }
    }

    public function down(): void
    {
        foreach (array_reverse(self::TABLES) as $name) {
            Schema::dropIfExists($name);
        }
    }

    private function start(Blueprint $table, string $name): void
    {
        $table->uuid('id')->primary();
        $table->foreignUuid('tenant_id')->constrained('tenants');
        $table->unsignedBigInteger('old_id')->nullable();
        $table->unique(['tenant_id', 'old_id'], "{$name}_old_id_unique");
    }

    private function meta(Blueprint $table): void
    {
        $table->text('meta_description')->nullable();
        $table->text('meta_keywords')->nullable();
        $table->string('meta_author')->nullable();
    }

    private function texts(Blueprint $table): void
    {
        foreach (range(1, 6) as $number) {
            $table->text("text{$number}")->nullable();
        }
    }

    private function times(Blueprint $table): void
    {
        $table->timestampsTz();
        $table->timestampTz('deleted_at')->nullable();
    }
};
