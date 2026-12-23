#!/bin/bash
# Prints the update feed for the built package. Goes to site/static/joomla/pattern-redirects.xml, AFTER the release exists.
cd "$(dirname "$0")"; z=$(ls dist/pkg_patternredirects_v*.zip) || exit 1; v=${z##*_v}; v=${v%.zip}
cat <<X
<?xml version="1.0" encoding="UTF-8"?>
<updates>
	<update>
		<name>Pattern Redirects</name>
		<description>Wildcard and regular expression redirects</description>
		<element>pkg_patternredirects</element>
		<type>package</type>
		<client>site</client>
		<version>$v</version>
		<infourl title="Changes">https://github.com/agentoprimus/joomla-pattern-redirects/releases</infourl>
		<downloads>
			<downloadurl type="full" format="zip">https://github.com/agentoprimus/joomla-pattern-redirects/releases/download/v$v/pkg_patternredirects_v$v.zip</downloadurl>
		</downloads>
		<sha512>$(sha512sum $z | cut -d' ' -f1)</sha512>
		<tags><tag>stable</tag></tags>
		<targetplatform name="joomla" version="[56]\..*"/>
		<php_minimum>8.1</php_minimum>
	</update>
</updates>
X
