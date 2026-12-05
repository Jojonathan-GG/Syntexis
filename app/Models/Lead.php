<?php

namespace App\Models;

use Database\Factories\LeadFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * An inbound enquiry from the public contact form.
 *
 * Leads are not scoped to an organization: they arrive before a workspace
 * exists. A lead is a sales record, not product data.
 */
class Lead extends Model
{
    /** @use HasFactory<LeadFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'email',
        'company',
        'need',
        'message',
        'status',
        'ip_address',
    ];

    /**
     * The enquiry categories the form offers.
     *
     * @return array<string, string>
     */
    public static function needs(): array
    {
        return [
            'quote' => 'A quote for my team',
            'enterprise' => 'Enterprise or SSO',
            'migration' => 'Moving off another tool',
            'solo' => 'Setting up a single workspace',
            'other' => 'Something else',
        ];
    }
}
