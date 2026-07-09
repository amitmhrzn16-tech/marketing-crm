<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name', 'email', 'password', 'role', 'avatar_url', 'is_active', 'permissions', 'monthly_target',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'password'          => 'hashed',
        'role'              => UserRole::class,
        'is_active'         => 'boolean',
        'permissions'       => 'array',
    ];

    public const PERMISSIONS = [
        // Content actions
        'email_content'      => 'Create & send email content (Brevo)',
        'whatsapp_content'   => 'Create & send WhatsApp templates',
        'sms_content'        => 'Create & send SMS content',
        'manage_automations' => 'Create and edit automation triggers',
        'dispatch_scraper'   => 'Dispatch OpenClaw scrape jobs',

        // Module access
        'module_pipeline'    => 'Access: Pipeline (kanban)',
        'module_messages'    => 'Access: Messages (unified inbox)',
        'module_whatsapp'    => 'Access: WhatsApp chat',
        'module_reports'     => 'Access: Reports',
        'module_content'     => 'Access: Content Calendar & Media',
    ];

    public function hasRole(UserRole ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    public function hasPermission(string $permission): bool
    {
        if ($this->role === UserRole::Admin) return true;
        $perms = $this->permissions ?? [];
        return !empty($perms[$permission]);
    }

    public function assignedLeads()
    {
        return $this->hasMany(Lead::class, 'assigned_to');
    }

    public function assignedClients()
    {
        return $this->hasMany(Client::class, 'assigned_user_id');
    }

    public function dutySessions()
    {
        return $this->hasMany(DutySession::class)->latest('started_at');
    }

    public function clientVisits()
    {
        return $this->hasMany(ClientVisit::class)->latest('checkin_at');
    }

    /** The currently open duty session, if the user is on duty. */
    public function openDutySession(): ?DutySession
    {
        return $this->dutySessions()->whereNull('ended_at')->first();
    }

    public function contentSchedules()
    {
        return $this->hasMany(ContentSchedule::class, 'creator_id');
    }

    public function media()
    {
        return $this->hasMany(MediaVault::class, 'uploaded_by');
    }
}
