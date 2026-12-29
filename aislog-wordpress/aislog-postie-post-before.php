<?php 

namespace PDJR\AisLogPostiePostBefore;

/**********************************************************************
 * aislog-postie-post-before.php (c) 2026 Paul Reeve
 * 
 * WordPress plugin which implements a Postie 'post_before' filter that
 * processes incoming emails from 'aislog-uploader'.
 *
 * The filter iterates over post attachments creating new post content
 * which includes either a shortcode or a hyperlink for each extension.
 * Attachments with a name of the form 'filename.ext' result in a
 * shotcode of the form '[ext url=pathname_to_attachment]'. If an
 * attached filename has no extension then a simple hyperlink to the
 * attachment is inserted instead of a shotcode.
 */

function post_before($post) {
  $matches = array();

  $newContent = "";
  $prefix="";
  $attachments = get_attached_media('', $post['ID']);
  if (!empty($attachments)) {
    foreach ($attachments as $attachmentId => $attachment) {
      $attachmentPathname = get_attached_file($attachmentId);
      $attachmentFilename = pathinfo($attachmentPathname, PATHINFO_BASENAME);
      $attachmentExtension = pathinfo($attachmentPathname, PATHINFO_EXTENSION);
      if ($attachmentExtension == "zip") {
        $zip = new \ZipArchive;
	      if ($zip->open($attachmentPathname)) {
          for ($i = 0; $i < $zip->numFiles; $i++) {
	          $name = $zip->getNameIndex($i);
	          $shortcode = pathinfo($zip->getNameIndex($i), PATHINFO_EXTENSION);
	          $url = sprintf("zip://%s#%s", $attachmentFilename, $name ); 
            $newContent .= sprintf("[%s url='%s']<br>\n", $shortcode, $url);
	          if ($shortcode == 'ais') $prefix = sprintf("[placenames url='zip://%s']", $attachmentFilename);
	        }
	      }
      }
    }
  }
  $post['post_content'] = "<h2>$prefix</h2>\n<p>\n{$newContent}</p>\n";

  return($post);
}

add_filter('postie_post_before', 'PDJR\AisLogPostiePostBefore\post_before', 10, 2);

?>
