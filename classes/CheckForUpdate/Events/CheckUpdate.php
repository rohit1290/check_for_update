<?php

namespace CheckForUpdate\Events;

class CheckUpdate {
  
  public static function Table() {
    elgg_call(ELGG_IGNORE_ACCESS, function() {
      $plugins = pluginGetList();
      foreach ($plugins as $plugin_id => $plugin) {
        if($plugin['github_url'] == "") { continue; }
        // Get Plugin Object
        $plugin_obj = elgg_get_plugin_from_id($plugin_id);
        
        // Github version
        $github_parts = explode("/", $plugin['github_url']);
        $github_owner = $github_parts[3];
        $github_repo = $github_parts[4];
        
        // Github Composer Version
        $github_composer = getGithubComposerVer($github_owner, $github_repo);
        
        // Github Tag Name
        $github_rel = getGitProperty("https://api.github.com/repos/$github_owner/$github_repo/releases/latest");
        $latest_tag_name = $github_rel['tag_name'] ?? '-';
        
        // Github SHA ID
        $github_tags = getGitProperty("https://api.github.com/repos/$github_owner/$github_repo/tags");
        if (count($github_tags) > 0) {
          if ($latest_tag_name == "" || $latest_tag_name == null) {
            $latest_tag_name = $github_tags[0]['name'];
          }
          
          // foreach ($github_tags as $github_tag) {
          // 	if ($github_tag['name'] == $latest_tag_name) {
          // 		$github_sha = $github_tag['commit']['sha'];
          // 		break;
          // 	}
          // }
        }
        
        $path = $plugin_obj->getPath();
        $adv_commit = "-";
        if(file_exists("{$path}.git")) {
          $nowpath = getcwd();
          chdir($path);
          $github_sha = exec("git rev-parse HEAD");
          chdir($nowpath);
          
          if(strlen($github_sha) == 40) {
            // # of advance commit
            $adv_commit = 0;
            $github_commits = getGitProperty("https://api.github.com/repos/$github_owner/$github_repo/commits");
            if(count($github_commits) > 0) {
              foreach ($github_commits as $github_commit) {
                if(array_key_exists('sha', $github_commit)) {
                  if ($github_commit['sha'] == $github_sha) {
                    break;
                  }
                }
                $adv_commit++;
              }
            }
          }
        }
        
        $latest_tag_name = str_replace(["v"," "], "", $latest_tag_name);
        $latest_tag_name = trim($latest_tag_name);
        if ($latest_tag_name != $plugin['github_tag_name']) {
          elgg_call(ELGG_IGNORE_ACCESS | ELGG_SHOW_DISABLED_ENTITIES, function() use ($plugin_obj, $latest_tag_name) {
            $plugin_obj->setSetting('github_tag_name', $latest_tag_name);
          });
        }
        $github_composer = trim($github_composer);
        if ($github_composer != $plugin['github_composer']) {
          elgg_call(ELGG_IGNORE_ACCESS | ELGG_SHOW_DISABLED_ENTITIES, function() use ($plugin_obj, $github_composer) {
            $plugin_obj->setSetting('github_composer', $github_composer);
          });
        }
        $adv_commit = trim($adv_commit);
        if ($adv_commit != (int) $plugin['github_adv_commit']) {
          elgg_call(ELGG_IGNORE_ACCESS | ELGG_SHOW_DISABLED_ENTITIES, function() use ($plugin_obj, $adv_commit) {
            $plugin_obj->setSetting('github_adv_commit', $adv_commit);
          });
        }
        // Keep DB Connection Alive
        _elgg_services()->db->getConnection(\Elgg\Database\DbConfig::READ)->executeQuery("SELECT 1");
      }
      
      $time = time();
      elgg_get_plugin_from_id('check_for_update')->setSetting('github_update_time', $time);
    });
  }
  
  public static function Elgg() {
    $url = "https://api.github.com/repos/elgg/elgg/releases";
    $c = curl_init();
    curl_setopt($c, CURLOPT_URL, $url);
    curl_setopt($c, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($c, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows; U; Windows NT 5.1; en-US; rv:1.8.1.13) Gecko/20080311 Firefox/2.0.0.13');
    $content = curl_exec($c);
    curl_close($c);
    $result = json_decode($content, true);
    $current = elgg_get_release();
    $tag_name = 0;
    foreach ($result as $key => $v) {
      if ($key >= 5) break;
      if(GitCompare($current, $v['tag_name'], "<=")) {
        $tag_name = $v['tag_name'];
        break;
      }
    }
    if($tag_name != 0) {
      elgg_get_plugin_from_id('check_for_update')->setSetting('latest_release', $tag_name);
    }
  }
}