<?php

/*
 *  ========================================================================
 *  * Open eClass
 *  * E-learning and Course Management System
 *  * ========================================================================
 *  * Copyright 2003-2024, Greek Universities Network - GUnet
 *  *
 *  * Open eClass is an open platform distributed in the hope that it will
 *  * be useful (without any warranty), under the terms of the GNU (General
 *  * Public License) as published by the Free Software Foundation.
 *  * The full license can be read in "/info/license/license_gpl.txt".
 *  *
 *  * Contact address: GUnet Asynchronous eLearning Group
 *  *                  e-mail: info@openeclass.org
 *  * ========================================================================
 *
 */

require_once '../../include/baseTheme.php';
require_once 'include/lib/hierarchy.class.php';
require_once 'include/lib/user.class.php';
header('Content-Type: application/json; charset=utf-8');

global $is_power_user;

$tree = new Hierarchy();
$user = new User();
$requestId = 0;
if (isset($_POST['id'])) {
    $requestId = intval($_POST['id']);
}
$nodes = array();
$data = array();

// initialize options
$options = (isset($_POST['options']) && is_array($_POST['options'])) ? $_POST['options'] : array();
$tree_array = (array_key_exists('tree', $options) && is_array($options['tree']) && $options['tree'] != null) ? $options['tree'] : array();
$exclude = (array_key_exists('exclude', $options)) ? intval($options['exclude']) : null;
$where = (array_key_exists('where', $options)) ? $options['where'] : '';
$codesuffix = (array_key_exists('codesuffix', $options) && $options['codesuffix'] === 'true');
$defaults = (array_key_exists('defaults', $options)) ? $options['defaults'] : array();
$allowables = (array_key_exists('allowables', $options) && is_array($options['allowables']) && $options['allowables'] != null) ? $options['allowables'] : array();
$allow_only_defaults = (array_key_exists('allow_only_defaults', $options) && ($options['allow_only_defaults'] === 'true' || $options['allow_only_defaults'] === true || $options['allow_only_defaults'] === 1 || $options['allow_only_defaults'] === '1'));
$mark_allow_user = (strstr($where, 'allow_user') !== false);
$mark_allow_course = (strstr($where, 'allow_course') !== false);

// preload all nodes
$allnodes = array();
Database::get()->queryFunc("select * from hierarchy order by lft", function($row) use (&$allnodes) {
    $allnodes[] = $row;
});

// preload all user's nodes
$usernodes = array();
if ($uid) {
    $usernodes = $user->getDepartmentNodes($uid);
}

// initialize vars
$defs = (is_array($defaults)) ? $defaults : array(intval($defaults));
$subdefs = ($allow_only_defaults) ? $tree->buildSubtrees($defs, $allnodes) : array();
$suballowed = ($allowables != null) ? $tree->buildSubtrees($allowables, $allnodes) : null;
$excludeLft = 0;
$excludeRgt = 0;
$fetchNodeById = "select * from hierarchy where id = ?d";

if ($exclude != null) {
    $exnode = Database::get()->querySingle($fetchNodeById, $exclude);
    if ($exnode) {
        $excludeLft = intval($exnode->lft);
        $excludeRgt = intval($exnode->rgt);
    }
}

// Check user access restrictions
$has_access_restrictions = false;
$allowed_ids = array();
$visible_ids = array();

if (!$is_power_user) {
    if ($allow_only_defaults && !empty($subdefs)) {
        $has_access_restrictions = true;
        $allowed_ids = array_map('intval', $subdefs);
    } elseif ($suballowed != null && !empty($suballowed)) {
        $has_access_restrictions = true;
        $allowed_ids = array_map('intval', $suballowed);
    } elseif (get_config('restrict_teacher_owndep') && $uid && !empty($usernodes)) {
        $userdep_ids = array();
        foreach ($usernodes as $un) {
            $userdep_ids[] = intval($un->id);
        }
        $subuser = $tree->buildSubtrees($userdep_ids, $allnodes);
        if (!empty($subuser)) {
            $has_access_restrictions = true;
            $allowed_ids = array_map('intval', $subuser);
        }
    }
}

if ($has_access_restrictions) {
    $visible_map = array();
    foreach ($allowed_ids as $aid) {
        $visible_map[intval($aid)] = true;
    }

    foreach ($allnodes as $node) {
        if (isset($visible_map[intval($node->id)])) {
            foreach ($allnodes as $ancestor) {
                if (intval($ancestor->lft) < intval($node->lft) && intval($ancestor->rgt) > intval($node->rgt)) {
                    $visible_map[intval($ancestor->id)] = true;
                }
            }
        }
    }
    $visible_ids = array_keys($visible_map);
}

// Handler for jstree AJAX search
if (isset($_GET['search']) || isset($_POST['str'])) {
    $searchStr = isset($_POST['str']) ? trim($_POST['str']) : '';
    $nodeIds = array();

    if (mb_strlen($searchStr) >= 3) {
        $cleanSearch = removeGreekAccents($searchStr);
        $matchingNodes = array();
        foreach ($allnodes as $node) {
            if ($exclude != null && $excludeLft > 0 && $node->lft >= $excludeLft && $node->rgt <= $excludeRgt) {
                continue;
            }

            // Only match nodes user has access to
            if ($has_access_restrictions && !in_array(intval($node->id), $allowed_ids)) {
                continue;
            }

            $name = Hierarchy::unserializeLangField($node->name);
            $code = !empty($node->code) ? $node->code : '';

            $cleanName = removeGreekAccents($name);
            $cleanCode = removeGreekAccents($code);

            if (mb_stripos($cleanName, $cleanSearch) !== false || ($cleanCode && mb_stripos($cleanCode, $cleanSearch) !== false)) {
                $matchingNodes[] = $node;
            }
        }

        foreach ($matchingNodes as $match) {
            $nodeIds[] = strval($match->id);
            foreach ($allnodes as $ancestor) {
                if ($ancestor->lft < $match->lft && $ancestor->rgt > $match->rgt) {
                    $nodeIds[] = strval($ancestor->id);
                }
            }
        }
        $nodeIds = array_values(array_unique($nodeIds));
    }

    echo json_encode($nodeIds);
    exit();
}

if ($requestId <= 0) {
    $nodes = $tree->buildRootsArray();

    foreach ($tree_array as $key => $value) {
        $data[] = array(
            "id" => $key,
            "text" => $value
        );
    }
} else {
    // calculate 1st child's lft value, if exists
    $searchLft = 0;
    $parent = Database::get()->querySingle($fetchNodeById, $requestId);
    if ($parent && ($parent->rgt - $parent->lft) > 1) {
        $searchLft = intval($parent->lft) + 1;
    }

    // get 1st child's all neighbour elements
    if ($searchLft > 0) {
        $tree->loopTree(function($node) use (&$nodes, &$searchLft) {
            $nlft = intval($node->lft);
            if ($nlft === $searchLft) {
                $nodes[] = $node;
                $searchLft = intval($node->rgt) + 1;
            }
        }, $allnodes);
    }
}

foreach ($nodes as $node) {
    if ($has_access_restrictions && !in_array(intval($node->id), $visible_ids)) {
        continue;
    }

    $disabled = false;

    if (!$is_power_user) {
        if (($mark_allow_course && !$node->allow_course) ||
            ($mark_allow_user && !$node->allow_user) ||
            ($allow_only_defaults && !in_array($node->id, $subdefs)) ||
            ($suballowed != null && !in_array($node->id, $suballowed))) {
            $disabled = true;
        }
        // exclude
        if ($node->lft >= $excludeLft && $node->rgt <= $excludeRgt) {
            $disabled = true;
        }
    }

    $class1 = $disabled ? 'nosel' : '';
    $class2 = classOfUserNodes($usernodes, $node);
    $class = (strlen($class2) > 0) ? $class1 . ' ' . $class2 : $class1;
    $valcode = ($codesuffix && strlen($node->code) > 0) ? ' (' . $node->code . ')' : '';

    $has_children = false;
    if (($node->rgt - $node->lft) > 1) {
        if ($has_access_restrictions) {
            foreach ($allnodes as $desc) {
                if (intval($desc->lft) > intval($node->lft) && intval($desc->rgt) < intval($node->rgt) && in_array(intval($desc->id), $visible_ids)) {
                    $has_children = true;
                    break;
                }
            }
        } else {
            $has_children = true;
        }
    }

    $data[] = array(
        "id" => $node->id,
        "text" => Hierarchy::unserializeLangField($node->name) . $valcode,
        "state" => array("disabled" => $disabled),
        "children" => $has_children,
        "li_attr" => array(
            "tabindex" => intval($node->order_priority)
        ),
        "a_attr" => array(
            "class" => $class
        )
    );
}

echo json_encode($data);
exit();

function classOfUserNodes($usernodes, $node) {
    foreach($usernodes as $usernode) {
        if ($usernode->id === $node->id || ($node->lft < $usernode->lft && $node->rgt > $usernode->rgt)) {
            return 'jstree-strong';
        }
    }
    return '';
}

function removeGreekAccents($str) {
    $accents = ['ά', 'έ', 'ή', 'ί', 'ό', 'ύ', 'ώ', 'ΐ', 'ΰ', 'Ά', 'Έ', 'Ή', 'Ί', 'Ό', 'Ύ', 'Ώ'];
    $plain   = ['α', 'ε', 'η', 'ι', 'ο', 'υ', 'ω', 'ι', 'υ', 'α', 'ε', 'η', 'ι', 'ο', 'υ', 'ω'];
    return str_replace($accents, $plain, mb_strtolower($str, 'UTF-8'));
}
