<?php use Nexora\Domain\Money; ?>
<tr data-line>
<td><label><span class="sr-only">Description</span><textarea name="items[<?=e($i)?>][description]" rows="2" maxlength="500" required placeholder="Product or service"><?=e($item['description'])?></textarea></label></td>
<td><input name="items[<?=e($i)?>][unit]" maxlength="25" required aria-label="Unit" value="<?=e($item['unit'])?>"></td>
<?php foreach(['quantity'=>['Quantity',3,'quantity_milli'],'price'=>['Unit price',$t->scale(),'price_minor'],'discount'=>['Discount percent',2,'discount_bps'],'tax'=>['Tax percent',2,'tax_bps']] as $key=>[$label,$precision,$col]):?>
<td><input name="items[<?=e($i)?>][<?=e($key)?>]" inputmode="decimal" aria-label="<?=e($label)?>" required data-money="<?=e($key)?>" value="<?=e(Money::decimal((int)$item[$col],$precision))?>"></td><?php endforeach;?>
<td class="right monetary" data-line-total></td><td><button type="button" class="icon-btn" data-remove-line aria-label="Remove line item" title="Remove line item"><?=icon('trash-2')?></button></td>
</tr>
