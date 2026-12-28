<?php

declare(strict_types=1);

namespace App\Mcp;

/** The right a tool needs. The value completes the sentence "This needs …" in a refusal. */
enum ToolRight: string
{
    case None = 'a valid API token';
    case ViewPage = 'access to the page';
    case WriteProfile = 'write access to the profile of the page';
    case WriteDesign = 'write access to the design of the page';
    case WriteLinks = 'write access to the links of the page';
    case WriteSupport = 'write access to the support entries of the page';
    case ReadStatistics = 'access to the statistics of the page';
    case ChangeAddress = 'the right to change the address of the page';
    case PlaceImages = 'the right to upload images to the page, and media access for library files';
    case ReadMedia = 'read access to the media library';
    case WriteMedia = 'write access to the media library';
    case CreatePages = 'the right "Create pages"';
    case DeletePages = 'the right "Delete pages" and access to the page';
    case ReadLegalTexts = 'a right for legal texts';
    case SaveLegalTexts = 'the right to create or edit legal texts';
    case DeleteLegalTexts = 'the right to delete legal texts, and "Manage instance" for an assigned text';
    case AssignLegalTexts = 'the right to edit legal texts and access to the page';
    case AssignInstanceLegalTexts = 'the right for instance-wide legal texts';
    case EditInfrastructure = 'the right to edit the infrastructure details';
    case InstallThemes = 'the right to install themes';
    case UninstallThemes = 'the right to uninstall themes';
    case Invite = 'the right "Manage employees", or "Manage instance" to invite an account owner';
    case ManageEmployees = 'the right "Manage employees"';
    case ManageInstance = 'the right "Manage instance"';
}
