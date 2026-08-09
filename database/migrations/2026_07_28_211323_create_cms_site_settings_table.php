<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('cms_site_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->onDelete('cascade');

            // Basic Site Information
            $table->string('site_title')->default('Safe Eduman');
            $table->string('site_tagline')->nullable();
            $table->text('site_description')->nullable();

            // Logo and Branding
            $table->foreignId('header_logo_asset_id')->nullable()->constrained('assets')->nullOnDelete();
            $table->foreignId('footer_logo_asset_id')->nullable()->constrained('assets')->nullOnDelete();
            $table->foreignId('favicon_asset_id')->nullable()->constrained('assets')->nullOnDelete();
            $table->string('eiin', 20)->nullable();

            // Public-site theming: a named preset key, plus per-token overrides on top of it.
            $table->string('color_scheme', 32)->nullable();
            $table->json('brand_colors')->nullable();

            // Header call-to-action buttons: one in the utility top bar, one beside the
            // main nav. Both halves are needed for the public site to render a button.
            $table->string('header_topbar_cta_label')->nullable();
            $table->string('header_topbar_cta_url', 500)->nullable();
            $table->string('header_cta_label')->nullable();
            $table->string('header_cta_url', 500)->nullable();

            // Contact Information
            $table->string('contact_email')->nullable();
            $table->string('contact_phone')->nullable();
            $table->string('contact_address')->nullable();

            // Footer
            $table->text('footer_description')->nullable();
            // Repeater of footer link columns: [{ "title": "Quick Links", "menu_id": 3 }].
            // Ordered as authored — the array index is the column order on the site.
            $table->json('footer_menus')->nullable();
            // Rich text (sanitized HTML) for the copyright line in the footer's bottom bar,
            // and the menu rendered beside it (privacy policy, terms and conditions, …).
            $table->text('footer_copyright')->nullable();
            $table->foreignId('footer_bottom_menu_id')->nullable()->constrained('menus')->nullOnDelete();

            // Social Media
            $table->string('facebook_url')->nullable();
            $table->string('twitter_url')->nullable();
            $table->string('linkedin_url')->nullable();
            $table->string('youtube_url')->nullable();
            $table->string('instagram_url')->nullable();

            // SEO and Analytics
            $table->text('google_analytics_code')->nullable();
            $table->text('google_tag_manager_code')->nullable();
            $table->text('meta_keywords')->nullable();

            // Additional Settings
            $table->json('additional_settings')->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            // Ensure one settings record per branch
            $table->unique('branch_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cms_site_settings');
    }
};
