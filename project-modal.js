document.addEventListener('DOMContentLoaded', function() {
    const modal = document.getElementById('editProjectModal');
    const closeButton = document.querySelector('.close-modal');
    const cancelButton = document.querySelector('.cancel-btn');
    const editButtons = document.querySelectorAll('.edit-btn');
    
    // Form elements
    const projectIdInput = document.getElementById('project_id');
    const titleInput = document.getElementById('title');
    const abstractInput = document.getElementById('abstract');
    const specializationSelect = document.getElementById('specialization');
    
    // Function to open the modal with project data
    function openModal(projectId, title, abstract, specialization) {
        // Set form values
        projectIdInput.value = projectId;
        titleInput.value = title;
        abstractInput.value = abstract;
        specializationSelect.value = specialization;
        
        // Show modal with animation
        modal.classList.add('active');
        document.body.style.overflow = 'hidden'; // Prevent scrolling
    }
    
    // Function to close the modal
    function closeModal() {
        modal.classList.remove('active');
        document.body.style.overflow = 'auto'; // Re-enable scrolling
    }
    
    // Add event listeners to all edit buttons
    editButtons.forEach(button => {
        button.addEventListener('click', function() {
            const projectId = this.getAttribute('data-id');
            const title = this.getAttribute('data-title');
            const abstract = this.getAttribute('data-abstract');
            const specialization = this.getAttribute('data-specialization');
            
            openModal(projectId, title, abstract, specialization);
        });
    });
    
    // Close modal when clicking the × button
    if (closeButton) {
        closeButton.addEventListener('click', closeModal);
    }
    
    // Close modal when clicking the Cancel button
    if (cancelButton) {
        cancelButton.addEventListener('click', closeModal);
    }
    
    // Close modal when clicking outside the modal content
    window.addEventListener('click', function(event) {
        if (event.target === modal) {
            closeModal();
        }
    });
    
    // Prevent form submission if validation fails
    const editForm = document.getElementById('editProjectForm');
    if (editForm) {
        editForm.addEventListener('submit', function(event) {
            // Simple validation
            if (!titleInput.value.trim()) {
                alert('Please enter a project title');
                event.preventDefault();
                return false;
            }
            
            if (!specializationSelect.value) {
                alert('Please select a specialization');
                event.preventDefault();
                return false;
            }
            
            if (!abstractInput.value.trim()) {
                alert('Please enter an abstract');
                event.preventDefault();
                return false;
            }
            
            // Submit form if validation passes
            return true;
        });
    }
});