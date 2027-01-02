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

        $look = $this->templateLook();
        $this->assertInstanceOf( 'eZContentObject', $look );
        $this->assertSame( (int)$object->attribute( 'id' ), (int)$look->attribute( 'id' ) );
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
        $class = new ezpClass( 'Tagged', 'tagged', '<tags>' );
        $attribute = $class->add( 'Tags', 'tags', 'ezkeyword' );
        $class->store();
        $this->addObjectWithKeyword( (int)$class->id, (int)$attribute->attribute( 'id' ), 'lighthouse' );

        $this->assertSame( array( 'lighthouse' ), $this->tagCloud( array( 'class_identifier' => 'tagged' ) ) );
        $this->assertSame( array(), $this->tagCloud( array( 'class_identifier' => 'folder' ) ) );
        $this->assertNoFailedStatement();
    }

    /** A published object with one keyword, in the section that everybody may read */
    private function addObjectWithKeyword( $classID, $attributeID, $keyword )
    {
        foreach ( array(
            "INSERT INTO ezcontentobject ( id, contentclass_id, current_version, status, name, remote_id, owner_id, section_id, language_mask, initial_language_id )
             VALUES ( 85001, $classID, 1, 1, 'Tagged', 'tagged_object', 14, 1, 3, 2 )",
            "INSERT INTO ezcontentobject_tree ( node_id, main_node_id, parent_node_id, contentobject_id, contentobject_version, contentobject_is_published, depth, path_string, path_identification_string, is_hidden, is_invisible, remote_id )
             VALUES ( 85001, 85001, 2, 85001, 1, 1, 2, '/1/2/85001/', 'tagged', 0, 0, 'tagged_node' )",
            "INSERT INTO ezcontentobject_attribute ( id, version, contentobject_id, contentclassattribute_id, data_type_string, language_code, language_id )
             VALUES ( 85001, 1, 85001, $attributeID, 'ezkeyword', 'eng-GB', 3 )",
            "INSERT INTO ezkeyword ( id, class_id, keyword ) VALUES ( 85001, $classID, '$keyword' )",
            "INSERT INTO ezkeyword_attribute_link ( id, keyword_id, objectattribute_id ) VALUES ( 85001, 85001, 85001 )" ) as $sql )
            $this->assertNotFalse( eZDB::instance()->query( $sql ) );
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
