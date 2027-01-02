<?php
/**
 * File containing the ezWebinUnknownContentTypeTest class
 *
 * @copyright Copyright (C) 1998 - 2027 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package tests
 */

require_once dirname( __DIR__ ) . '/autoloads/ezpagedata.php';
require_once dirname( __DIR__ ) . '/autoloads/eztagcloud.php';

/**
 * The operators of the page layout and of the tag cloud ask for a content type that the installation does not have:
 * nothing is found, and no statement fails. PostgreSQL refuses an empty text as the id of a content type, where MySQL
 * and SQLite find nothing.
 *
 * Runs with the test tools of the kernel, from the directory of the installation:
 * php tests/runtests.php --dsn postgresql://user@host/database --db-per-test extension/ezwebin/tests
 */
class ezWebinUnknownContentTypeTest extends ezpDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // A failed statement is an exception that the test shows; in a transaction the kernel would end the run
        eZDB::instance()->setErrorHandling( eZDB::ERROR_HANDLING_EXCEPTIONS );
        expDegradedRender::reset();
    }

    public function testThePageDataWithoutTheContentType()
    {
        $this->removeTheContentType();
        $this->assertFalse( $this->templateLook() );
        $this->assertNoFailedStatement();
    }

    public function testThePageDataInsideATransaction()
    {
        $this->removeTheContentType();
        $db = eZDB::instance();
        $db->begin();
        $this->assertFalse( $this->templateLook() );
        $this->assertNoFailedStatement();
        $this->assertTrue( (bool)$db->commit() );
    }

    public function testThePageDataWithTheContentType()
    {
        $this->removeTheContentType();
        $class = new ezpClass( 'Look', 'template_look', '<title>' );
        $class->add( 'Title', 'title' );
        $class->store();
        $this->assertFalse( $this->templateLook(), 'no object yet' );

        $object = new ezpObject( 'template_look', 2 );
        $object->title = 'Our look';
        $object->publish();

        $look = $this->templateLook();
        $this->assertInstanceOf( 'eZContentObject', $look );
        $this->assertSame( 'Our look', $look->attribute( 'name' ) );
        $this->assertNoFailedStatement();
    }

    /** The clean data of the kernel has the content type template_look: here it gets another identifier */
    private function removeTheContentType()
    {
        $class = eZContentClass::fetchByIdentifier( 'template_look' );
        $this->assertInstanceOf( 'eZContentClass', $class );
        $class->setAttribute( 'identifier', 'another_look' );
        $class->store();
        $this->assertFalse( eZContentClass::classIDByIdentifier( 'template_look' ) );
    }

    /** @return eZContentObject|false what the operator gives the page layout as template_look */
    private function templateLook()
    {
        $tpl = eZTemplate::factory();
        $tpl->setVariable( 'ui_context', 'navigation' );
        $tpl->setVariable( 'uri_string', '' );
        $value = null;
        $operator = new eZPageData();
        $operator->modify( $tpl, 'ezpagedata', array(), '', '', $value, array( 'params' => array() ) );
        return $value['template_look'];
    }

    public function testTheTagCloudOfAnUnknownContentTypeIsEmpty()
    {
        $this->assertFalse( eZContentClass::classIDByIdentifier( 'no_such_type' ) );
        $db = eZDB::instance();
        $db->begin();
        $this->tagCloud( array( 'class_identifier' => 'no_such_type' ) );
        $this->assertNoFailedStatement();
        $this->assertTrue( (bool)$db->commit() );
    }

    public function testTheTagCloudOfAContentType()
    {
        $class = new ezpClass( 'Tagged', 'tagged', '<title>' );
        $class->add( 'Title', 'title' );
        $class->add( 'Tags', 'tags', 'ezkeyword' );
        $class->store();
        $object = new ezpObject( 'tagged', 2 );
        $object->title = 'With a keyword';
        $object->tags = 'lighthouse';
        $object->publish();

        $this->assertSame( array( 'lighthouse' ), $this->tagCloud( array( 'class_identifier' => 'tagged' ) ) );
        $this->assertSame( array(), $this->tagCloud( array( 'class_identifier' => 'folder' ) ) );
        $this->assertNoFailedStatement();
    }

    /** @return string[] the keywords the operator hands to its template */
    private function tagCloud( array $parameters )
    {
        $tpl = eZTemplate::factory();
        $namespace = '';
        $value = null;
        $named = array( 'params' => $parameters );
        $operator = new eZTagCloud();
        $operator->modify( $tpl, 'eztagcloud', array(), $namespace, $namespace, $value, $named );
        return array_map( 'strval', array_column( $tpl->variable( 'tag_cloud' ), 'tag' ) );
    }

    /**
     * On PostgreSQL a failed statement makes every later one of the same transaction fail. The kernel also keeps what
     * a page shows after one out of the caches, and counts them.
     */
    private function assertNoFailedStatement()
    {
        $this->assertSame( array(), expDegradedRender::reasons(), 'failed statements' );
        $rows = eZDB::instance()->arrayQuery( 'SELECT count(*) AS count FROM ezcontentclass' );
        $this->assertIsArray( $rows, 'the next statement fails too' );
        $this->assertGreaterThan( 0, (int)$rows[0]['count'] );
    }
}
