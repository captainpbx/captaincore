<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use CaptainPbx\CaptainCore\Config\ConfigProvider;
use CaptainPbx\CaptainCore\Dialplan\DialplanProvider;
use CaptainPbx\CaptainCore\Destination\DestinationCategoryProvider;
use CaptainPbx\CaptainCore\FeatureCode\FeatureCodeProvider;
use CaptainPbx\CaptainCore\Events\DomainEventConsumer;
use CaptainPbx\CaptainCore\Jobs\JobHandler;
use CaptainPbx\CaptainCore\Jobs\JobTypeProvider;
use CaptainPbx\CaptainCore\SystemWatch\WidgetProvider;
use CaptainPbx\CaptainCore\Notification\PlatformHealthAlert;
use CaptainPbx\CaptainCore\Security\Identity\IdentityProvider;
use CaptainPbx\CaptainCore\DataPack\DataPackContributor;
use CaptainPbx\CaptainCore\Bulk\BulkSheetProvider;
use CaptainPbx\CaptainCore\Importing\ImportMediaTarget;
use CaptainPbx\CaptainCore\Importing\ImportTarget;

/**
 * Register Captain Core src/ and every captainpbx-modules/{id}/backend tree for DI + Console.
 */
return static function (ContainerConfigurator $container): void {
    $root = dirname(__DIR__, 2); // /usr/src/captaincore
    $modulesDir = function_exists('captain_modules_dir') ? captain_modules_dir() : dirname($root) . '/captainpbx-modules';

    $services = $container->services()
        ->defaults()
        ->autowire()
        ->autoconfigure()
        ->bind('string $modulesDirectory', $modulesDir)
        ->bind('string $frameworkDatabaseDir', $root . '/database')
        ->bind('string $captaincoreI18nDir', $root . '/i18n');

    $services->instanceof(ConfigProvider::class)->tag('captain.config_provider');
    $services->instanceof(\CaptainPbx\CaptainCore\Config\ConfigOverlay::class)->tag('captain.config_overlay');
    $services->instanceof(DialplanProvider::class)->tag('captain.dialplan_provider');
    $services->instanceof(\CaptainPbx\CaptainCore\Dialplan\InternalDialInclude::class)->tag('captain.internal_dial_include');
    $services->instanceof(\CaptainPbx\CaptainCore\Telephony\DialNumberReservation::class)->tag('captain.dial_number_reservation');
    $services->instanceof(\CaptainPbx\CaptainCore\Database\Audit\AuditSkipTables::class)->tag('captain.audit_skip_tables');
    $services->instanceof(DestinationCategoryProvider::class)->tag('captain.destination_category');
    $services->instanceof(\CaptainPbx\CaptainCore\Destination\DestinationUsage::class)->tag('captain.destination_usage');
    $services->instanceof(FeatureCodeProvider::class)->tag('captain.feature_code_provider');
    $services->instanceof(DomainEventConsumer::class)->tag('captain.event_consumer');
    $services->instanceof(\CaptainPbx\CaptainCore\Asterisk\FeatureStateRehydrate::class)->tag('captain.feature_state_rehydrate');
    $services->instanceof(IdentityProvider::class)->tag('captain.identity_provider');
    $services->instanceof(JobTypeProvider::class)->tag('captain.job_type_provider');
    $services->instanceof(JobHandler::class)->tag('captain.job_handler');
    $services->instanceof(WidgetProvider::class)->tag('captain.systemwatch_widget');
    $services->instanceof(PlatformHealthAlert::class)->tag('captain.platform_health_alert');
    $services->instanceof(DataPackContributor::class)->tag('captain.datapack_contributor');
    $services->instanceof(\CaptainPbx\CaptainCore\Telephony\CallNoteProvider::class)->tag('captain.call_note_provider');
    $services->instanceof(\CaptainPbx\CaptainCore\Telephony\CallLineQuality::class)->tag('captain.call_line_quality');
    $services->instanceof(\CaptainPbx\CaptainCore\Telephony\CallConnections::class)->tag('captain.call_connections');
    $services->instanceof(BulkSheetProvider::class)->tag('captain.bulk_sheet_provider');
    $services->instanceof(ImportTarget::class)->tag('captain.import_target');
    $services->instanceof(ImportMediaTarget::class)->tag('captain.import_media_target');
    $services->instanceof(\CaptainPbx\CaptainCore\Importing\ImportBulkTarget::class)->tag('captain.import_bulk_target');
    $services->instanceof(\CaptainPbx\CaptainCore\Module\ModuleInstallListener::class)->tag('captain.module_install_listener');

    foreach (captain_php_classes_in($root . '/src', [
        'autoload.php',
        'geoip/MaxMind/',
        'geoip/GeoIpLookup.php',
        'module/ModuleManifest.php',
        'module/ModuleMenuItem.php',
        'module/ModuleInstallListener.php',
        'module/channel/ChannelIndex.php',
        'module/channel/ChannelPackage.php',
        'module/channel/Semver.php',
        'database/exception/',
        'database/tenant/',
        'database/schema/Column.php',
        'database/schema/Blueprint.php',
        'database/schema/SchemaDocument.php',
        'database/migration/DiscoveredMigration.php',
        'database/migration/YamlMigration.php',
        'database/repository/TableDefinition.php',
        'database/repository/Records.php',
        'database/audit/AuditEvent.php',
        'database/validation/ValidationException.php',
        'database/retention/RetentionPolicy.php',
        'database/Dsn.php',
        'database/Ulid.php',
        'security/Identity.php',
        'security/AccessDeniedException.php',
        'security/apitoken/ApiTokenIssuer.php',
        'security/AuthenticationException.php',
        'security/CsrfRejectedException.php',
        'security/RateLimitedException.php',
        'http/NotFoundException.php',
        'http/ConflictException.php',
        'tenancy/TenantNotFoundException.php',
        'security/identity/IdentityProvider.php',
        'security/identity/UnimplementedIdentityProvider.php',
        'config/ConfigFragment.php',
        'dialplan/CallStep.php',
        'dialplan/DialplanFragment.php',
        'destination/DestinationCategoryProvider.php',
        'destination/DestinationRef.php',
        'destination/BuiltinDestinationCategory.php',
        'featurecode/FeatureCodeProvider.php',
        'featurecode/FeatureCodeDecl.php',
        'featurecode/FeatureCodePattern.php',
        'featurecode/EffectiveFeatureCode.php',
        'featurecode/FeatureCodeOverrideStore.php',
        'events/CelRow.php',
        'events/AmiEventRow.php',
        'events/AmiBusEntry.php',
        'events/DomainEvent.php',
        'events/DomainEventConsumer.php',
        'events/DomainEventPublisher.php',
        'events/CelSource.php',
        'events/AmiEventSource.php',
        'events/AmiEventBus.php',
        'asterisk/EndpointName.php',
        'asterisk/PjsipObjectInventory.php',
        'asterisk/ManagerUserName.php',
        'asterisk/AmiClient.php',
        'asterisk/AmiConnectionConfig.php',
        'asterisk/AmiFrame.php',
        'asterisk/AriClient.php',
        'security/AccountDirectory.php',
        'security/AccountProvisioner.php',
        'security/IdentityRefresher.php',
        'security/UserIdentityDirectory.php',
        'security/UserLookup.php',
        'security/LinkedUserDirectory.php',
        'tenancy/TeamDirectory.php',
        'security/MfaDirectory.php',
        'security/UserExtensionScope.php',
        'security/EmptyUserExtensionScope.php',
        'security/PasswordAuthenticator.php',
        'telephony/RtpMediaPorts.php',
        'telephony/DefaultRtpMediaPorts.php',
        'telephony/ApplianceMediaAddress.php',
        'telephony/EmptyApplianceMediaAddress.php',
        'telephony/BrowserIceServers.php',
        'telephony/DefaultBrowserIceServers.php',
        'telephony/ExtensionLookup.php',
        'telephony/ExtensionDialHints.php',
        'telephony/CallingPolicyLookup.php',
        'telephony/NullCallingPolicyLookup.php',
        'telephony/EmptyExtensionLookup.php',
        'telephony/EmptyExtensionDialHints.php',
        'telephony/EmptyDeviceDirectory.php',
        'telephony/DeviceDirectory.php',
        'telephony/SipIdentityRemap.php',
        'telephony/NullSipIdentityRemap.php',
        'telephony/CallLineQuality.php',
        'telephony/CallNoteProvider.php',
        'telephony/CallRecordScope.php',
        'telephony/EmptyCallRecordScope.php',
        'telephony/ExtensionSelfService.php',
        'telephony/EmptyExtensionSelfService.php',
        'telephony/VoicemailSelfService.php',
        'telephony/EmptyVoicemailSelfService.php',
        'telephony/SoftphoneBootstrap.php',
        'telephony/EmptySoftphoneBootstrap.php',
        'telephony/RecentCallList.php',
        'telephony/TrunkDirectory.php',
        'telephony/TrunkLinkCleanup.php',
        'telephony/VoicemailDialHints.php',
        'telephony/VoicemailMailboxPort.php',
        'telephony/PromptLookup.php',
        'telephony/EmptyPromptLookup.php',
        'telephony/MohClassLookup.php',
        'telephony/EmptyMohClassLookup.php',
        'telephony/TenantParkingLot.php',
        'telephony/EmptyTenantParkingLot.php',
        'telephony/SoundLanguageLookup.php',
        'telephony/EmptySoundLanguageLookup.php',
        'console/ModuleClassLoader.php',
        'console/CaptainArgvAliases.php',
        'systemwatch/WidgetProvider.php',
        'notification/PlatformHealthAlert.php',
        'jobs/JobType.php',
        'jobs/JobInstance.php',
        'ops/SystemAgentResult.php',
        'media/SpeechSynthesizer.php',
        'media/SpeechUsageSource.php',
        'media/NullSpeechSynthesizer.php',
        'mail/Mailer.php',
        'mail/MailRoute.php',
        'mail/SmtpMailer.php',
        'mail/NullMailer.php',
        'mail/MailerFactory.php',
        'mail/MailSettingsStore.php',
        'mail/SettingsAwareMailer.php',
        'mail/MailTestMessage.php',
        'http/NotificationController.php',
        'http/CaptainCoreStatusController.php',
        'http/NavController.php',
        'http/I18nController.php',
        'queue/QueueDirectory.php',
        'queue/QueueMembership.php',
        'queue/QueueLiveState.php',
        'queue/QueueFacts.php',
        'datapack/ExportOptions.php',
        'datapack/ImportOptions.php',
        'datapack/DataPackEstimate.php',
        'datapack/DataPackImportReport.php',
        'datapack/DataPackVerifyReport.php',
        'datapack/DataPackCapability.php',
        'datapack/PackSink.php',
        'datapack/PackSource.php',
        'datapack/TenantTableDataPack.php',
        'storage/LocalObjectStorage.php',
        'storage/S3CompatibleObjectStorage.php',
        'storage/SftpObjectStorage.php',
    ]) as $class) {
        $services->set($class);
    }

    foreach (captain_module_dirs_in($modulesDir) as $id => $dir) {
        $backend = $dir . '/backend';
        if (!is_dir($backend)) {
            continue;
        }

        $exclude = [];
        if ($id === 'auth') {
            $exclude = [
                'identity/IdentityProviderCatalog.php',
                'service/AuthService.php',
            ];
        }
        if ($id === 'systemwatch') {
            $exclude = ['service/SystemWatchService.php'];
        }

        foreach (captain_php_classes_in($backend, $exclude) as $class) {
            $services->set($class);
        }
    }
};
