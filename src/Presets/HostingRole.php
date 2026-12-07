<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Presets;

enum HostingRole: string
{
    case Primary = 'primary';
    case Secondary = 'secondary';
}
