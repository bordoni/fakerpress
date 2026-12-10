<?php
/**
 * Puts back a string Strauss rewrites by mistake in the prefixed copy of Faker.
 *
 * Since 0.29.0 Strauss reads the en_US job title 'Composer' as the Composer namespace it is prefixing
 * and writes it as 'FakerPress\ThirdParty\Composer', which a generated user or company would then get
 * as a job title. Strauss has no setting that leaves a namespace alone inside a string.
 *
 * Runs right after Strauss, from the `strauss` and `strauss-release` Composer scripts, over every file
 * of the prefixed Faker, so the same word in another locale is put back too. It stops the build when
 * the en_US job title is not there in either form, so the bundled Faker never ships with a missing or
 * rewritten value. Delete this file and its script lines once a Strauss release leaves the string alone:
 * a build from a clean checkout then prints "already right" instead of "put back".
 *
 * Usage: php dev/strauss-fixup.php
 *
 * @since 0.12.0
 */

$faker = __DIR__ . '/../vendor/prefixed/fakerphp/faker/src/Faker';
$wrong = "'FakerPress\\ThirdParty\\Composer'";
$right = "'Composer'";
$fixed = 0;

$files = is_dir( $faker ) ? new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $faker, FilesystemIterator::SKIP_DOTS ) ) : [];
foreach ( $files as $file ) {
	$code = file_get_contents( $file->getPathname() );
	if ( $code === false ) {
		fwrite( STDERR, 'dev/strauss-fixup.php: could not read ' . $file->getPathname() . PHP_EOL );
		exit( 1 );
	}
	// Strauss has written namespaces in strings with one or two backslashes, depending on the release.
	$code = str_replace( [ $wrong, str_replace( '\\', '\\\\', $wrong ) ], $right, $code, $count );
	if ( $count === 0 ) {
		continue;
	}
	if ( file_put_contents( $file->getPathname(), $code ) === false ) {
		fwrite( STDERR, 'dev/strauss-fixup.php: could not write ' . $file->getPathname() . PHP_EOL );
		exit( 1 );
	}
	$fixed += $count;
}

$company = $faker . '/Provider/en_US/Company.php';
if ( ! is_readable( $company ) || strpos( (string) file_get_contents( $company ), $right ) === false ) {
	fwrite( STDERR, "dev/strauss-fixup.php: the 'Composer' job title is not in the prefixed Faker en_US Company provider, or that file is missing. Check what Strauss wrote there." . PHP_EOL );
	exit( 1 );
}

echo $fixed > 0
	? "dev/strauss-fixup.php: put back the 'Composer' job title in the prefixed Faker." . PHP_EOL
	: "dev/strauss-fixup.php: the 'Composer' job title is already right." . PHP_EOL;
