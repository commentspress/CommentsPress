// Softaculous calls formcheck() before it submits the install form.
function formcheck(){
	if(window.check_punycode && !check_punycode($('admin_email').value)){
		alert('{{err_ademail}}');
		return false;
	}
	if(!/^(?=.*[0-9])(?=.*[^A-Za-z0-9\s])(?=.*[A-Z])(?=.*[a-z])\S{8,}$/.test($('admin_pass').value)){
		alert('{{err_pass}}');
		return false;
	}
	return true;
}
