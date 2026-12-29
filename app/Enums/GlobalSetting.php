<?php

declare(strict_types=1);

namespace App\Enums;

enum GlobalSetting: string
{
    case ForgotPassword = 'forgot_password_feature';
    case CentralLegalTextManagement = 'central_legal_text_management';
    case StrictEuComplianceMode = 'strict_eu_compliance_mode';
    case EmailInvites = 'email_invites_feature';
    case McpServer = 'mcp_server';
}
