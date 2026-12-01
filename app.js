(function () {
  'use strict';

  const productGrid = document.getElementById('productGrid');
  if (productGrid) {
    const cart = new Map();
    const cartItems = document.getElementById('cartItems');
    const productSearch = document.getElementById('productSearch');
    const noProductResult = document.getElementById('noProductResult');
    const paidInput = document.getElementById('paidInput');
    const checkoutButton = document.getElementById('checkoutButton');

    const formatRupiah = (number) => 'Rp ' + Math.round(number).toLocaleString('id-ID');
    const getTotal = () => Array.from(cart.values()).reduce((sum, item) => sum + item.price * item.qty, 0);
    const getCount = () => Array.from(cart.values()).reduce((sum, item) => sum + item.qty, 0);

    function renderCart() {
      if (cart.size === 0) {
        cartItems.innerHTML = '<div class="cart-empty"><span class="cart-empty-icon">🛒</span><strong>Keranjang masih kosong</strong><small>Pilih barang di sebelah kiri.</small></div>';
      } else {
        cartItems.innerHTML = '';
        cart.forEach((item, id) => {
          const row = document.createElement('div');
          row.className = 'cart-row';
          const info = document.createElement('div');
          info.className = 'cart-row-info';
          const name = document.createElement('strong');
          name.textContent = item.name;
          const price = document.createElement('small');
          price.textContent = formatRupiah(item.price) + ' / item';
          info.append(name, price);

          const controls = document.createElement('div');
          controls.className = 'quantity-controls';
          const minus = document.createElement('button');
          minus.type = 'button'; minus.textContent = '−'; minus.setAttribute('aria-label', 'Kurangi ' + item.name);
          minus.addEventListener('click', () => updateQuantity(id, -1));
          const quantity = document.createElement('span'); quantity.textContent = String(item.qty);
          const plus = document.createElement('button');
          plus.type = 'button'; plus.textContent = '+'; plus.setAttribute('aria-label', 'Tambah ' + item.name);
          plus.disabled = item.qty >= item.stock;
          plus.addEventListener('click', () => updateQuantity(id, 1));
          controls.append(minus, quantity, plus);

          const subtotal = document.createElement('strong');
          subtotal.className = 'cart-subtotal';
          subtotal.textContent = formatRupiah(item.price * item.qty);
          row.append(info, controls, subtotal);
          cartItems.appendChild(row);
        });
      }

      const total = getTotal();
      document.getElementById('itemCount').textContent = String(getCount());
      document.getElementById('grandTotal').textContent = formatRupiah(total);
      document.getElementById('cartJson').value = JSON.stringify(Array.from(cart.values()).map(item => ({ id: item.id, qty: item.qty })));
      checkoutButton.disabled = cart.size === 0;
      updateChange();
    }

    function updateQuantity(id, delta) {
      const item = cart.get(id);
      if (!item) return;
      item.qty += delta;
      if (item.qty <= 0) cart.delete(id);
      else if (item.qty > item.stock) item.qty = item.stock;
      renderCart();
    }

    function updateChange() {
      const total = getTotal();
      const paid = Number(paidInput.value || 0);
      document.getElementById('changePreview').textContent = formatRupiah(Math.max(0, paid - total));
      checkoutButton.disabled = cart.size === 0 || paid < total;
    }

    productGrid.querySelectorAll('.product-card').forEach(button => {
      button.addEventListener('click', () => {
        const id = Number(button.dataset.id);
        const existing = cart.get(id);
        if (existing) {
          if (existing.qty < existing.stock) existing.qty += 1;
        } else {
          cart.set(id, {
            id,
            name: button.dataset.name,
            category: button.dataset.category,
            price: Number(button.dataset.price),
            stock: Number(button.dataset.stock),
            qty: 1
          });
        }
        renderCart();
      });
    });

    productSearch.addEventListener('input', () => {
      const term = productSearch.value.trim().toLocaleLowerCase('id-ID');
      let visible = 0;
      productGrid.querySelectorAll('.product-card').forEach(card => {
        const match = (card.dataset.name + ' ' + card.dataset.category).toLocaleLowerCase('id-ID').includes(term);
        card.hidden = !match;
        if (match) visible++;
      });
      noProductResult.hidden = visible !== 0;
    });

    document.getElementById('clearCart').addEventListener('click', () => {
      if (cart.size && window.confirm('Kosongkan semua barang di keranjang?')) {
        cart.clear(); paidInput.value = ''; renderCart();
      }
    });

    paidInput.addEventListener('input', updateChange);
    document.getElementById('checkoutForm').addEventListener('submit', event => {
      if (cart.size === 0 || Number(paidInput.value || 0) < getTotal()) {
        event.preventDefault();
        window.alert('Pastikan keranjang terisi dan uang pembayaran mencukupi.');
      } else if (!window.confirm('Simpan transaksi dan kurangi stok barang?')) {
        event.preventDefault();
      }
    });

    renderCart();
  }

  const editModal = document.getElementById('editModal');
  if (editModal) {
    const closeModal = () => { editModal.hidden = true; };
    document.querySelectorAll('.edit-product').forEach(button => {
      button.addEventListener('click', () => {
        document.getElementById('editProductId').value = button.dataset.id;
        document.getElementById('editProductName').value = button.dataset.name;
        document.getElementById('editProductCategory').value = button.dataset.category;
        document.getElementById('editProductPrice').value = button.dataset.price;
        document.getElementById('editProductStock').value = button.dataset.stock;
        editModal.hidden = false;
        document.getElementById('editProductName').focus();
      });
    });
    document.getElementById('closeEditModal').addEventListener('click', closeModal);
    document.getElementById('cancelEdit').addEventListener('click', closeModal);
    editModal.addEventListener('click', event => { if (event.target === editModal) closeModal(); });
    document.addEventListener('keydown', event => { if (event.key === 'Escape') closeModal(); });
  }
})();
