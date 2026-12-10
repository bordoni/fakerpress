<?php
/**
 * Puts back a string Strauss rewrites by mistake in the prefixed copy of Faker.
 *
 * Since 0.29.0 Strauss reads the en_US job title 'Composer' as the Composer namespace it is prefixing
 * and writes it as 'FakerPress\ThirdParty\Composer', which a generated user or company would then get
 * as a job title. Strauss has no setting that leaves a namespace alone inside a string.
 *
 * Runs right after Strauss, from the `strauss` and `strauss-release` Composer scripts. It stops the build
 * when the job title is not there in either form, so the bundled Faker never ships with a missing or
 * rewritten value. Delete this file and its script lines once a Strauss release leaves the string alone:
 * a build from a clean checkout then prints "already right" instead of "put back".
 *
 * Usage: php dev/strauss-fixup.php
 *
 * @since 0.12.0
 */

$file  = __DIR__ . '/../vendor/prefixed/fakerphp/faker/src/Faker/Provider/en_US/Company.php';
$wrong = "'FakerPress\\ThirdParty\\Composer'";
$right = "'Composer'";

$code = is_readable( $file ) ? (string) file_get_contents( $file ) : '';
// Strauss has written namespaces in strings with one or two backslashes, depending on the release.
$fixed = str_replace( [ $wrong, str_replace( '\\', '\\\\', $wrong ) ], $right, $code, $count );

if ( strpos( $fixed, $right ) === false ) {
	fwrite( STDERR, "dev/strauss-fixup.php: the 'Composer' job title is not in the prefixed Faker en_US Company provider, or that file is missing. Check what Strauss wrote there." . PHP_EOL );
	exit( 1 );
}

if ( $count === 0 ) {
	echo "dev/strauss-fixup.php: the 'Composer' job title is already right." . PHP_EOL;
	exit( 0 );
}

if ( file_put_contents( $file, $fixed ) === false ) {
	fwrite( STDERR, "dev/strauss-fixup.php: could not write the prefixed Faker en_US Company provider." . PHP_EOL );
	exit( 1 );
}

echo "dev/strauss-fixup.php: put back the 'Composer' job title in the prefixed Faker." . PHP_EOL;
