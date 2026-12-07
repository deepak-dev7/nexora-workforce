<?php
use Nexora\Services\Accounts;
field('name','Organization name','text',$organization['name']??'',[],true,['maxlength'=>150]);
field('category','Business category','select',$organization['category']??'',array_combine(Accounts::CATEGORIES,Accounts::CATEGORIES));
field('owner_name','Owner name','text',$organization['owner_name']??'',[],true,['maxlength'=>150]);
field('address','Registered address','textarea',$organization['address']??'',[],false,['maxlength'=>1000]);
field('phone','Business phone','tel',$organization['phone']??'',[],false,['maxlength'=>40]);
field('email','Business email','email',$organization['email']??'',[],false,['maxlength'=>200]);
field('gstin','Tax registration number (GSTIN, if applicable)','text',$organization['gstin']??'',[],false,['maxlength'=>30]);
