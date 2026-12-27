{*
    The hotel's photo in a box of its own shape: the checkout card, the
    booking page's hero, the phone's stay summary. The box crops it
    (object-fit: cover).
    Params:
      pair   the CS-Cart image pair
      width  how wide a thumbnail to ask for
    By width alone, and never wider than the photo: CS-Cart fills up a
    thumbnail of another shape, or wider than its photo, with white, and the
    card then shows white bands beside the photo and no round corners.
*}
{$travel_photo_x = $pair.detailed.image_x|default:$pair.icon.image_x|default:0}
{if $travel_photo_x > 0 && $travel_photo_x < $width}{$width = $travel_photo_x}{/if}
{include file="common/image.tpl" images=$pair image_width=$width no_ids=true}
