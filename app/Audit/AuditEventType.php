<?php

namespace App\Audit;

/** Protokollierte Ereignisarten (Konzept 17.5). Der Wert ist der gespeicherte Schlüssel; Texte in lang/<Sprache>/audit.php. */
enum AuditEventType: string
{
    case Login = 'auth.login';
    case LoginFailed = 'auth.login_failed';
    case Logout = 'auth.logout';
    case PasswordReset = 'auth.password_reset';
    case PasswordChanged = 'auth.password_changed';
    case UserLocked = 'user.locked';
    case UserInvited = 'user.invited';
    case ResponsibilityChanged = 'user.responsibility_changed';
    case UserDisabled = 'user.disabled';
    case UserEnabled = 'user.enabled';
    case SupportRequested = 'support.requested';
    case SupportApproved = 'support.approved';
    case SupportDenied = 'support.denied';
    case SupportRevoked = 'support.revoked';
    case SupportExpired = 'support.expired';
    case SupportEntered = 'support.entered';
    case SupportLeft = 'support.left';
    case SupportUsed = 'support.used';
    case SiteResponsiblesChanged = 'site.responsibles_changed';
    case RoleCreated = 'role.created';
    case RoleUpdated = 'role.updated';
    case RoleDeleted = 'role.deleted';
    case RoleAssigned = 'role.assigned';
    case RoleRevoked = 'role.revoked';
    case MfaEnabled = 'mfa.enabled';
    case MfaDisabled = 'mfa.disabled';
    case MfaReset = 'mfa.reset';
    case MfaFailed = 'mfa.failed';
    case MfaRecoveryUsed = 'mfa.recovery_used';
    case MfaRecoveryRegenerated = 'mfa.recovery_regenerated';
    case TenantCreated = 'tenant.created';
    case TenantUpdated = 'tenant.updated';
    case TenantSuspended = 'tenant.suspended';
    case TenantActivated = 'tenant.activated';
    case PlatformAdminCreated = 'platform.admin_created';
    case ModuleEnabled = 'module.enabled';
    case ModuleDisabled = 'module.disabled';
    case LicenseAssigned = 'license.assigned';
    case LicenseRenewed = 'license.renewed';
    case SupportAccessStarted = 'support.access_started';
    case SupportAccessEnded = 'support.access_ended';
    case DocumentDownloaded = 'document.downloaded';
    case DocumentUploaded = 'document.uploaded';
    case DocumentUpdated = 'document.updated';
    case DocumentBlocked = 'document.blocked';
    case AiTranslationConfigured = 'ai.translation_configured';
    case AiTranslationRequested = 'ai.translation_requested';
    case AiTranslationFailed = 'ai.translation_failed';
    case IntegrationConfigured = 'integration.configured';
    case IntegrationLinked = 'integration.linked';
    case IntegrationUnlinked = 'integration.unlinked';
    case IntegrationImported = 'integration.imported';
    case TemporaryAccessInvited = 'temporary_access.invited';
    case TemporaryAccessRevoked = 'temporary_access.revoked';
    case OrganizationEnding = 'organization.ending';
    case OrganizationEndingCancelled = 'organization.ending_cancelled';
    case OrganizationErased = 'organization.erased';
    case RetentionConfigured = 'retention.configured';
    case ExportCreated = 'export.created';
    case ExportDownloaded = 'export.downloaded';
    case StatusChanged = 'status.changed';
    case Locked = 'record.locked';
    case Released = 'record.released';
    case ComponentAttached = 'device.component_attached';
    case ComponentDetached = 'device.component_detached';
    case ComponentSwapped = 'device.component_swapped';
    case QrIssued = 'device.qr_issued';
    case DeviceHandedOver = 'device.handed_over';
    case MaintenanceCompleted = 'maintenance.completed';
    case ReportGenerated = 'report.generated';
    case InspectionCompleted = 'inspection.completed';
    case InspectionAmended = 'inspection.amended';
    case FindingResolved = 'finding.resolved';
    case ServiceCreated = 'service.created';
    case ServiceStatusChanged = 'service.status_changed';
    case ServiceAssigned = 'service.assigned';
    case ServiceReopened = 'service.reopened';
    case ServiceAttachmentReported = 'service.attachment_reported';
    case ServiceAppointment = 'service.appointment';
    case WarrantyCreated = 'warranty.created';
    case WarrantyExtended = 'warranty.extended';
    case WarrantyClaimRecorded = 'warranty.claim_recorded';
    case WarrantyClaimDecided = 'warranty.claim_decided';
    case ServiceWorkDocumented = 'service.work_documented';
    case TrainingAnonymized = 'training.anonymized';
    case TrainingParticipantsChanged = 'training.participants_changed';
    case QrDeactivated = 'device.qr_deactivated';
    case ModelCreated = 'model.created';
    case ModelUpdated = 'model.updated';
    case ModelDeleted = 'model.deleted';
    case Purged = 'audit.purged';

    public function label(): string
    {
        return __('audit.events.'.str_replace('.', '_', $this->value));
    }
}
