<?php

/**
 * Prints the site's stylesheets: the default skin, or the mobile pages' skin.
 */
class SKIN {

    public $skin = 'default';

    public $skins = [
        'default' => [
            'global' => 'default',
            'screen' => '',
            'mobile' => '',
            'print' => 'default',
            'extra' => ''
        ],
        'mobile' => [
            'global' => '',
            'screen' => '',
            'mobile' => 'default',
            'print' => 'default',
            'extra' => ''
        ]
    ];

    /**
     *
     */
    public function set_skin($skin) {

        if (isset($skin) && isset($this->skins[$skin])) {
            $this->skin = $skin;
        } else {
            $this->skin = "default";
        }

        twfy_debug("SKIN", "Skin set to '" . $this->skin . "'");
    }

    /**
     *
     */
    public function output_stylesheets() {

        print "\t<!-- skin: " . $this->skin . " -->\n";

        // Utility classes for new/updated page layouts; built by `make tailwind-build`.
        ?>
        <link rel="stylesheet" href="<?php echo WEBPATH; ?>style/tailwind/tailwind.css?v=41" type="text/css">
        <?php

        // The array of stylesheets to use for this skin.
        $skinstyles = $this->skins[$this->skin];

        if (isset($skinstyles["global"]) && $skinstyles["global"] != "") {
            ?>
            <link rel="stylesheet" href="<?php echo WEBPATH; ?>style/<?php echo $skinstyles['global']; ?>/global.css?v=7"
                type="text/css">
            <link rel="stylesheet"
                href="<?php echo WEBPATH; ?>style/<?php echo $skinstyles['global']; ?>/layout.css?v=4"
                type="text/css">
            <?php
        }
        // The canonical OAF footer (every page, via layout/footer.blade.php) - vendored
        // from openaustralia/oaf-standard-footer, unmodified. Bump ?v= only when
        // that repo's own oaf-footer.css version comment changes. Loaded after
        // global.css/layout.css deliberately: layout.css's legacy a:link/a:visited
        // rules are the same specificity (0,1,1) as this file's own ".oaf-footer a"
        // rule, and a tie goes to whichever stylesheet loads last - loading this
        // first meant every footer link fell back to layout.css's blue/purple
        // instead of the footer's own teal.
        ?>
        <link rel="stylesheet" href="<?php echo WEBPATH; ?>style/default/oaf-footer.css?v=1" type="text/css">
        <?php
        if (isset($skinstyles["screen"]) && $skinstyles["screen"] != "") {
            ?>
            <link rel="stylesheet" href="<?php echo WEBPATH; ?>style/<?php echo $skinstyles['screen']; ?>/screen.css"
                type="text/css" media="screen">
            <?php
        }
        if (isset($skinstyles["mobile"]) && $skinstyles["mobile"] != "") {
            ?>
            <link rel="stylesheet" href="<?php echo WEBPATH; ?>style/<?php echo $skinstyles['mobile']; ?>/layout_mobile.css?v=3"
                type="text/css">
            <link rel="stylesheet" href="<?php echo WEBPATH; ?>style/<?php echo $skinstyles['mobile']; ?>/mobile.css?v=3"
                type="text/css">
            <?php
            // Link tag should end in media="handheld"> but mobile's don't always obey that - I'm looking at you Windows Mobile 8/.
        }
        if (isset($skinstyles["extra"]) && $skinstyles["extra"] != "") {
            ?>
            <link rel="stylesheet" href="<?php echo WEBPATH; ?>style/<?php echo $skinstyles['extra']; ?>/extra.css" type="text/css"
                media="screen">
            <?php
        }
        if (
            isset($skinstyles["print"]) &&
            $skinstyles["print"] != ""
        ) {
            ?>
            <link rel="stylesheet" href="<?php echo WEBPATH; ?>style/<?php echo $skinstyles['print']; ?>/print.css" type="text/css"
                media="print">
            <?php
        }
    }

}
