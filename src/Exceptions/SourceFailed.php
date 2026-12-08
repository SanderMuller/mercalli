<?php declare(strict_types=1);

namespace SanderMuller\Mercalli\Exceptions;

/** A source that is present could not be read. The run stops and writes nothing. */
final class SourceFailed extends MercalliException {}
