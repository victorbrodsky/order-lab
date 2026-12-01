<?php
/**
 * Copyright (c) 2017 Cornell University
 *
 *  Licensed under the Apache License, Version 2.0 (the "License");
 *  you may not use this file except in compliance with the License.
 *  You may obtain a copy of the License at
 *
 *  http://www.apache.org/licenses/LICENSE-2.0
 *
 *  Unless required by applicable law or agreed to in writing, software
 *  distributed under the License is distributed on an "AS IS" BASIS,
 *  WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied.
 *  See the License for the specific language governing permissions and
 *  limitations under the License.
 */

namespace App\WikiportalBundle\Controller;

use App\UserdirectoryBundle\Controller\OrderAbstractController;
use App\UserdirectoryBundle\Entity\Document;
use App\WikiportalBundle\Entity\WikiPage;
use Symfony\Bridge\Twig\Attribute\Template;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Manage files uploaded to the Wiki Portal upload directory:
 * list (with wiki-page link status), delete, and replace
 * (upload a new file and update all wiki page links to it).
 */
class PortalFileManagerController extends OrderAbstractController
{

    #[Route(path: '/manage-uploaded-files', name: 'wikiportal_manage_files', methods: ['GET'])]
    #[Template('AppWikiportalBundle/Default/manage-files.html.twig')]
    public function manageFilesAction(Request $request)
    {
        if (false === $this->isGranted('ROLE_WIKIPORTAL_EDITOR')) {
            return $this->redirect($this->generateUrl('wikiportal-nopermission'));
        }

        $em = $this->getDoctrine()->getManager();

        //files uploaded to the Wiki Portal upload directory
        //(LIKE 'wikiportal%' also matches the legacy 'wikiportaluploadpath' dir)
        $documents = $em->getRepository(Document::class)->createQueryBuilder('d')
            ->where('d.uploadDirectory LIKE :uploaddir')
            ->setParameter('uploaddir', 'private/Uploaded/wikiportal%')
            ->orderBy('d.id', 'ASC')
            ->getQuery()->getResult();

        //scan all wiki pages for file-view/file-download references
        $pages = $em->getRepository(WikiPage::class)->findBy(array(), array('fullPath' => 'ASC'));
        $linksByDoc = array(); //document id => array of ['page'=>WikiPage,'titles'=>[...]]
        foreach ($pages as $page) {
            $body = $page->getBody();
            if (!$body) {
                continue;
            }
            //<a href=".../file-download/{id}...">TITLE</a>
            if (preg_match_all('#<a\b[^>]*href="[^"]*/file-download/(\d+)[^"]*"[^>]*>(.*?)</a>#is', $body, $m, PREG_SET_ORDER)) {
                foreach ($m as $match) {
                    $linksByDoc[(int)$match[1]][] = array(
                        'page' => $page,
                        'title' => trim(strip_tags(html_entity_decode($match[2])))
                    );
                }
            }
            //<img src=".../file-view/{id}..." alt="TITLE">
            if (preg_match_all('#<img\b[^>]*src="[^"]*/file-view/(\d+)[^"]*"[^>]*>#is', $body, $m, PREG_SET_ORDER)) {
                foreach ($m as $match) {
                    $title = '';
                    if (preg_match('#alt="([^"]*)"#i', $match[0], $alt)) {
                        $title = trim(html_entity_decode($alt[1]));
                    }
                    $linksByDoc[(int)$match[1]][] = array(
                        'page' => $page,
                        'title' => $title
                    );
                }
            }
        }

        $rows = array();
        foreach ($documents as $document) {
            $links = isset($linksByDoc[$document->getId()]) ? $linksByDoc[$document->getId()] : array();

            //pre-populated "File Title" for the replace dialog: first link title,
            //or the original file name when the file is not linked
            $fileTitle = $document->getOriginalnameClean();
            foreach ($links as $link) {
                if ($link['title']) {
                    $fileTitle = $link['title'];
                    break;
                }
            }

            //unique linked pages (a page may link a file more than once)
            $linkedPages = array();
            $titles = array();
            foreach ($links as $link) {
                $linkedPages[$link['page']->getId()] = $link['page'];
                if ($link['title'] && !in_array($link['title'], $titles, true)) {
                    $titles[] = $link['title'];
                }
            }

            $rows[] = array(
                'document' => $document,
                'links' => $links,
                'linkedPages' => array_values($linkedPages),
                'titles' => $titles,
                'fileTitle' => $fileTitle,
                'orphaned' => count($links) === 0
            );
        }

        return array(
            'sitename' => $this->getParameter('wikiportal.sitename'),
            'rows' => $rows
        );
    }

    /**
     * Delete the file: removes the Document record, the file and its
     * thumbnails from the server.
     */
    #[Route(path: '/manage-uploaded-files/delete/{id}', name: 'wikiportal_manage_file_delete', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function deleteFileAction(Request $request, $id)
    {
        if (false === $this->isGranted('ROLE_WIKIPORTAL_EDITOR')) {
            return $this->redirect($this->generateUrl('wikiportal-nopermission'));
        }

        $em = $this->getDoctrine()->getManager();
        $document = $em->getRepository(Document::class)->find($id);

        if (!$document || !$this->isWikiportalDocument($document)) {
            throw $this->createNotFoundException('Wiki Portal file not found: ' . $id);
        }

        $filename = $document->getOriginalnameClean();
        $this->deleteDocument($document, $request);

        $this->addFlash('notice', "File '" . $filename . "' has been deleted.");
        return $this->redirect($this->generateUrl('wikiportal_manage_files'));
    }

    /**
     * List wiki page links (file-download anchors, file-view images) that
     * point at documents which no longer exist ("orphan links").
     */
    #[Route(path: '/manage-links', name: 'wikiportal_manage_links', methods: ['GET'])]
    #[Template('AppWikiportalBundle/Default/manage-links.html.twig')]
    public function manageLinksAction(Request $request)
    {
        if (false === $this->isGranted('ROLE_WIKIPORTAL_EDITOR')) {
            return $this->redirect($this->generateUrl('wikiportal-nopermission'));
        }

        $em = $this->getDoctrine()->getManager();

        //only pages that can contain file references
        $pages = $em->getRepository(WikiPage::class)->createQueryBuilder('p')
            ->where('p.body LIKE :dl OR p.body LIKE :fv')
            ->setParameter('dl', '%file-download/%')
            ->setParameter('fv', '%file-view/%')
            ->orderBy('p.fullPath', 'ASC')
            ->getQuery()->getResult();

        $links = array();
        $docIds = array();
        foreach ($pages as $page) {
            $body = $page->getBody();

            //<a href=".../file-download/{id}...">TITLE</a>
            if (preg_match_all('#<a\b[^>]*href="[^"]*/(file-download|file-view)/(\d+)[^"]*"[^>]*>(.*?)</a>#is', $body, $m, PREG_SET_ORDER)) {
                foreach ($m as $match) {
                    $docId = (int)$match[2];
                    $links[] = array(
                        'page' => $page,
                        'docId' => $docId,
                        'type' => $match[1] === 'file-download' ? 'Download link' : 'Embedded image link',
                        'title' => trim(strip_tags(html_entity_decode($match[3])))
                    );
                    $docIds[$docId] = true;
                }
            }

            //<img src=".../file-view/{id}..." alt="TITLE">
            if (preg_match_all('#<img\b[^>]*src="[^"]*/(file-download|file-view)/(\d+)[^"]*"[^>]*>#is', $body, $m, PREG_SET_ORDER)) {
                foreach ($m as $match) {
                    $docId = (int)$match[2];
                    $title = '';
                    if (preg_match('#alt="([^"]*)"#i', $match[0], $alt)) {
                        $title = trim(html_entity_decode($alt[1]));
                    }
                    $links[] = array(
                        'page' => $page,
                        'docId' => $docId,
                        'type' => $match[1] === 'file-view' ? 'Embedded image' : 'Download link (img src)',
                        'title' => $title
                    );
                    $docIds[$docId] = true;
                }
            }
        }

        //single query for existing documents; orphans are ids not found
        $existing = array();
        if ($docIds) {
            $documents = $em->getRepository(Document::class)->findBy(array('id' => array_keys($docIds)));
            foreach ($documents as $document) {
                $existing[$document->getId()] = true;
            }
        }

        $orphanLinks = array();
        foreach ($links as $link) {
            if (!isset($existing[$link['docId']])) {
                $orphanLinks[] = $link;
            }
        }

        return array('orphanLinks' => $orphanLinks);
    }

    /**
     * Bulk delete: removes all selected Document records and their
     * files + thumbnails from the server (Platform Admin only).
     */
    #[Route(path: '/manage-uploaded-files/bulk-delete', name: 'wikiportal_manage_files_bulk_delete', methods: ['POST'])]
    public function bulkDeleteFilesAction(Request $request)
    {
        if (false === $this->isGranted('ROLE_PLATFORM_DEPUTY_ADMIN')) {
            return $this->redirect($this->generateUrl('wikiportal-nopermission'));
        }

        $em = $this->getDoctrine()->getManager();
        $ids = $request->request->all('selected');

        $deleted = 0;
        foreach ($ids as $id) {
            $document = $em->getRepository(Document::class)->find($id);
            if (!$document || !$this->isWikiportalDocument($document)) {
                continue;
            }
            $this->deleteDocument($document, $request);
            $deleted++;
        }

        $this->addFlash('notice', $deleted . " file(s) have been deleted.");
        return $this->redirect($this->generateUrl('wikiportal_manage_files'));
    }

    /**
     * Replace the file: a new file has been uploaded via the oneup endpoint
     * (newDocumentId). Updates all wiki page links to point at the new
     * document (and link titles to the posted title), then deletes the
     * old document.
     */
    #[Route(path: '/manage-uploaded-files/replace/{id}', name: 'wikiportal_manage_file_replace', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function replaceFileAction(Request $request, $id)
    {
        if (false === $this->isGranted('ROLE_WIKIPORTAL_EDITOR')) {
            return $this->redirect($this->generateUrl('wikiportal-nopermission'));
        }

        $em = $this->getDoctrine()->getManager();
        $oldDocument = $em->getRepository(Document::class)->find($id);

        if (!$oldDocument || !$this->isWikiportalDocument($oldDocument)) {
            throw $this->createNotFoundException('Wiki Portal file not found: ' . $id);
        }

        $newDocumentId = (int)$request->request->get('newDocumentId');
        $title = trim((string)$request->request->get('title'));

        if (!$newDocumentId || !$title) {
            $this->addFlash('warning', 'Replacement requires an uploaded file and a file title.');
            return $this->redirect($this->generateUrl('wikiportal_manage_files'));
        }

        $newDocument = $em->getRepository(Document::class)->find($newDocumentId);
        if (!$newDocument || !$this->isWikiportalDocument($newDocument) || $newDocument->getId() == $oldDocument->getId()) {
            $this->addFlash('warning', 'Invalid replacement file.');
            return $this->redirect($this->generateUrl('wikiportal_manage_files'));
        }

        //update all wiki pages: point file-view/file-download links at the
        //new document and rewrite the link titles
        $pages = $em->getRepository(WikiPage::class)->findAll();
        $updatedPages = 0;
        foreach ($pages as $page) {
            $body = $page->getBody();
            if (!$body || strpos($body, '/' . $id) === false) {
                continue;
            }
            $newBody = $this->replaceDocumentLinks($body, $id, $newDocumentId, $title);
            if ($newBody !== $body) {
                $page->setBody($newBody);
                $page->setUpdateuser($this->getUser());
                $updatedPages++;
            }
        }
        $em->flush();

        $oldFilename = $oldDocument->getOriginalnameClean();
        $this->deleteDocument($oldDocument, $request);

        $userSecUtil = $this->container->get('user_security_utility');
        $event = "Wiki file '" . $oldFilename . "' (document id=" . $id . ") replaced by '"
            . $newDocument->getOriginalnameClean() . "' (document id=" . $newDocumentId . "), "
            . $updatedPages . " page(s) updated.";
        $userSecUtil->createUserEditEvent($this->getParameter('wikiportal.sitename'), $event, $this->getUser(), $newDocument, $request, 'Document Replaced');

        $this->addFlash('notice', "File '" . $oldFilename . "' replaced by '" . $newDocument->getOriginalnameClean()
            . "'; links updated on " . $updatedPages . " page(s).");
        return $this->redirect($this->generateUrl('wikiportal_manage_files'));
    }

    /**
     * Document belongs to the Wiki Portal upload directory
     * (covers the legacy 'wikiportaluploadpath' dir as well)
     */
    private function isWikiportalDocument($document)
    {
        $uploadDirectory = (string)$document->getUploadDirectory();
        return strpos($uploadDirectory, 'private/Uploaded/wikiportal') === 0;
    }

    /**
     * Rewrite file-download/file-view references to $oldId so they point at
     * $newId, and update the link title (anchor text / img alt) to $title.
     */
    private function replaceDocumentLinks($body, $oldId, $newId, $title)
    {
        $oldId = (int)$oldId;
        $newId = (int)$newId;

        //download links: <a href=".../file-download/{id}...">TITLE</a>
        $body = preg_replace_callback(
            '#(<a\b[^>]*href="[^"]*/file-download/)' . $oldId . '([^"]*"[^>]*>)(.*?)(</a>)#is',
            function ($m) use ($newId, $title) {
                $linkTitle = $title !== '' ? htmlspecialchars($title, ENT_QUOTES) : $m[3];
                return $m[1] . $newId . $m[2] . $linkTitle . $m[4];
            },
            $body
        );

        //images: <img src=".../file-view/{id}..." alt="TITLE">
        $body = preg_replace_callback(
            '#(<img\b[^>]*src="[^"]*/file-view/)' . $oldId . '([^"]*"[^>]*>)#is',
            function ($m) use ($newId, $title) {
                $tag = $m[1] . $newId . $m[2];
                if ($title !== '') {
                    if (strpos($tag, 'alt="') !== false) {
                        $tag = preg_replace('#alt="[^"]*"#i', 'alt="' . htmlspecialchars($title, ENT_QUOTES) . '"', $tag);
                    } else {
                        $tag = preg_replace('#\s*/?>$#', ' alt="' . htmlspecialchars($title, ENT_QUOTES) . '"$0', $tag);
                    }
                }
                return $tag;
            },
            $body
        );

        return $body;
    }

    /**
     * Remove a Document record and its file + thumbnails from the server
     * (same steps as UploadController::deleteFileMethod).
     */
    private function deleteDocument($document, Request $request)
    {
        $em = $this->getDoctrine()->getManager();
        $documentId = $document->getId();
        $documentPath = $document->getFullServerPath(null, false);

        $em->remove($document);
        $em->flush();

        if ($documentPath && is_file($documentPath)) {
            unlink($documentPath);
        }
        $smallPath = $document->getFullServerPath('small', false);
        if ($smallPath && is_file($smallPath)) {
            unlink($smallPath);
        }
        $mediumPath = $document->getFullServerPath('medium', false);
        if ($mediumPath && is_file($mediumPath)) {
            unlink($mediumPath);
        }

        $userSecUtil = $this->container->get('user_security_utility');
        $eventDescription = "Document (id=" . $documentId . ") has been deleted from the server by " . $this->getUser();
        $userSecUtil->createUserEditEvent($this->getParameter('wikiportal.sitename'), $eventDescription, $this->getUser(), null, $request, 'Document Deleted');
    }
}
